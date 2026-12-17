<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\Panel\Cli\MigrateLegacyPanelMetaCommand;

/**
 * D3: after the branch that moved from a single serialized "book_details" meta to one meta
 * per field, displayPanel() still read the old meta first, so a site that upgraded would see
 * (and re-save) stale pre-upgrade values. This command performs the one-time, deterministic
 * move the new read order (also D3) depends on to be able to eventually drop the old branch.
 */
final class MigrateLegacyPanelMetaCommandTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_post_meta']           = [];
        $GLOBALS['wwp_test_update_post_meta_calls'] = [];
        $GLOBALS['wwp_test_delete_post_meta_calls'] = [];
    }

    public function testMigratesALegacyFieldToItsNewKeyAndDeletesTheOldOnes(): void
    {
        $GLOBALS['wwp_test_post_meta'][5] = [
            'book_details'      => 'legacy marker', // the old whole-panel meta
            'book_detailsisbn'  => '978-0-00-000000-0', // the old per-field meta
        ];

        $migrated = (new MigrateLegacyPanelMetaCommand())->migratePost(5, 'book_details', ['isbn']);

        $this->assertSame(1, $migrated);
        $this->assertSame('978-0-00-000000-0', $GLOBALS['wwp_test_post_meta'][5]['isbn'] ?? null);
        $this->assertArrayNotHasKey('book_details', $GLOBALS['wwp_test_post_meta'][5]);
        $this->assertArrayNotHasKey('book_detailsisbn', $GLOBALS['wwp_test_post_meta'][5]);
    }

    public function testNeverOverwritesAFieldThatAlreadyHasItsOwnValue(): void
    {
        $GLOBALS['wwp_test_post_meta'][5] = [
            'book_details'     => 'legacy marker',
            'book_detailsisbn' => 'old isbn',
            'isbn'             => 'already set by the new code',
        ];

        $migrated = (new MigrateLegacyPanelMetaCommand())->migratePost(5, 'book_details', ['isbn']);

        $this->assertSame(0, $migrated, 'A field that already has its own value must never be overwritten by the legacy one.');
        $this->assertSame('already set by the new code', $GLOBALS['wwp_test_post_meta'][5]['isbn']);
    }

    public function testDryRunWritesAndDeletesNothing(): void
    {
        $GLOBALS['wwp_test_post_meta'][5] = [
            'book_details'     => 'legacy marker',
            'book_detailsisbn' => '978-0-00-000000-0',
        ];

        $migrated = (new MigrateLegacyPanelMetaCommand())->migratePost(5, 'book_details', ['isbn'], true);

        $this->assertSame(1, $migrated, 'Dry run must still report what it would migrate.');
        $this->assertSame([], $GLOBALS['wwp_test_update_post_meta_calls']);
        $this->assertSame([], $GLOBALS['wwp_test_delete_post_meta_calls']);
        $this->assertArrayHasKey('book_details', $GLOBALS['wwp_test_post_meta'][5], 'Dry run must not touch the stored data.');
    }
}
