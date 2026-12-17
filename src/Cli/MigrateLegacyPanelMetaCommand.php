<?php

namespace WonderWp\Component\Panel\Cli;

/**
 * Migrates the 1.x panel meta layout (the whole panel serialized under its own id, plus
 * "<panelId><fieldName>" for each field) to the current layout (one meta per field, under the
 * field's own name) -- see panel.doc-notes.md, D3.
 *
 * Registered as `wp panel migrate-legacy-meta` when WP-CLI is loaded (init.php).
 *
 * WHEN TO RUN IT -- and when not to:
 * This command is **optional, pure cleanup**. PanelManager::displayPanel() already reads the
 * legacy meta as a fallback when the current per-field meta is missing, so a site that never
 * runs this command keeps working correctly: old posts keep showing and re-saving their
 * values, nothing is broken by leaving it unrun. Run it only when you actually want to stop
 * carrying both the legacy and the current meta for a panel -- for instance before relying on
 * a direct `get_post_meta($id, 'isbn')` read that bypasses the panel's own fallback, or to
 * shrink a wp_postmeta table that has accumulated a lot of 1.x rows. Run it once per panel, as
 * a deliberate, scheduled step (during a maintenance window, not while editors are actively
 * saving that post type -- see the race condition below), never automatically on every deploy.
 *
 * WHAT IT ACTUALLY DOES, concretely (see migratePost()):
 * - it finds every post of any (non-revision, non-attachment) type and status that still has a
 *   meta row literally named after the panel id, whatever that post type is today;
 * - for each field you list in --fields, it copies the value of the legacy "<panelId><field>"
 *   meta into the field's own key, but only if that key has no value of its own yet
 *   (metadata_exists() -- a value already saved by the current code, or by an earlier run of
 *   this same command, is never overwritten);
 * - **it then deletes the panel's whole-panel meta (the "<panelId>" row) unconditionally**, for
 *   every matched post, whether or not --fields covered every field that row actually holds.
 *   A field's value that lives only inside that serialized row, and that you forgot to list in
 *   --fields, is discarded right there -- not skipped, not kept for a later run. **Always pass
 *   every field of the panel**, not only the ones you believe still need migrating.
 * - it also deletes each listed field's own "<panelId><field>" row, migrated or not.
 *
 * IS IT REVERSIBLE? No. The deleted rows are not backed up anywhere by this command; the only
 * way back is a database restore. Always run with --dry-run first (it writes and deletes
 * nothing, only counts and reports what a real run would do) and check the count is what you
 * expect before dropping --dry-run.
 *
 * IS IT IDEMPOTENT? Running it again with the exact same arguments right after a successful
 * real run is a no-op: the whole-panel meta row it searches for (meta_key = $panelId) no longer
 * exists for any post it already processed, so the second run finds nothing and changes
 * nothing. It is NOT safe to treat as "catch-up later" for fields you left out the first time:
 * once the whole-panel row is deleted, their legacy value is already gone (see above), whatever
 * --fields you pass on a later run.
 *
 * WHAT IF IT RUNS AT THE WRONG TIME? Running it while editors are actively saving posts of the
 * affected type is the one case to avoid: between this command's metadata_exists() check and
 * its update_post_meta() call for a field, a concurrent save through the real edit screen could
 * write that field's current value, which this command's unconditional deletion of the
 * whole-panel row (and of each listed field's legacy row) would still carry out right after --
 * losing nothing of the concurrent save itself (it already wrote the current key), but
 * discarding legacy data from under a save that was relying on it as a fallback mid-request.
 * Run it during a maintenance window for the affected post type, not during business hours.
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
