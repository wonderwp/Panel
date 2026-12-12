<?php

namespace WonderWp\Component\Panel\Cli;

/**
 * One-time, deterministic migration from the 1.x panel meta layout (the whole panel
 * serialized under its own id, plus "<panelId><fieldName>" for each field) to the current
 * layout (one meta per field, under the field's own name) -- see panel.doc-notes.md, D3.
 *
 * Registered as `wp panel migrate-legacy-meta` when WP-CLI is loaded (init.php).
 */
class MigrateLegacyPanelMetaCommand
{
    /**
     * Migrates a panel's legacy meta to the current per-field meta keys.
     *
     * ## OPTIONS
     *
     * <panel-id>
     * : The panel id (the meta key the legacy, serialized panel value was stored under).
     *
     * --fields=<fields>
     * : Comma-separated list of the panel's field names to migrate.
     *
     * [--dry-run]
     * : Report what would change without writing or deleting anything.
     *
     * ## EXAMPLES
     *
     *     wp panel migrate-legacy-meta book_details --fields=isbn,author --dry-run
     *     wp panel migrate-legacy-meta book_details --fields=isbn,author
     *
     * @param array $args
     * @param array $assocArgs
     */
    public function __invoke(array $args, array $assocArgs)
    {
        $panelId = $args[0] ?? '';
        $fields  = array_filter(array_map('trim', explode(',', $assocArgs['fields'] ?? '')));
        $dryRun  = isset($assocArgs['dry-run']);

        if ($panelId === '' || empty($fields)) {
            \WP_CLI::error('Usage: wp panel migrate-legacy-meta <panel-id> --fields=field1,field2 [--dry-run]');
            return;
        }

        $query = new \WP_Query([
            'post_type'      => 'any',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_key'       => $panelId,
        ]);

        $totalMigrated = 0;
        foreach ($query->posts as $postId) {
            $totalMigrated += $this->migratePost((int) $postId, $panelId, $fields, $dryRun);
        }

        \WP_CLI::success(sprintf(
            '%s %d field value(s) across %d post(s).',
            $dryRun ? 'Would migrate' : 'Migrated',
            $totalMigrated,
            count($query->posts)
        ));
    }

    /**
     * Migrates one post's legacy panel meta. A field that already has its own value is never
     * overwritten -- the legacy value is simply discarded along with the rest of the panel's
     * legacy meta, which this always removes (dry run excepted), since the new key is what the
     * current code reads.
     *
     * @param int $postId
     * @param string $panelId
     * @param string[] $fields
     * @param bool $dryRun
     *
     * @return int the number of field values migrated for this post
     */
    public function migratePost(int $postId, string $panelId, array $fields, bool $dryRun = false): int
    {
        $migrated = 0;
        foreach ($fields as $field) {
            if (metadata_exists('post', $postId, $field)) {
                continue;
            }
            $legacyValue = get_post_meta($postId, $panelId . $field, true);
            if ($legacyValue === '') {
                continue;
            }
            if (!$dryRun) {
                update_post_meta($postId, $field, $legacyValue);
            }
            $migrated++;
        }

        if (!$dryRun) {
            delete_post_meta($postId, $panelId);
            foreach ($fields as $field) {
                delete_post_meta($postId, $panelId . $field);
            }
        }

        return $migrated;
    }
}
