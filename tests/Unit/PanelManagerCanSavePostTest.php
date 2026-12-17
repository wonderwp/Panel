<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\Panel\PanelManager;

/**
 * Unit coverage for PanelManager::canSavePost(), extracted out of savePanels()'s guard clause
 * (review of wonderwp/Panel#4) so its conditions -- a real post, no autosave, no revision, and
 * the edit_post capability -- can be exercised on their own. The DOING_AUTOSAVE branch is not
 * covered here: it reads a real PHP constant, which a test can define but never undefine, so
 * setting it would leak into every test that runs afterward in the same process.
 */
final class PanelManagerCanSavePostTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_caps']         = [];
        $GLOBALS['wwp_test_autosave_ids'] = [];
        $GLOBALS['wwp_test_revision_ids'] = [];
    }

    private function call(PanelManager $manager, $post, int $postId): bool
    {
        $reflected = new \ReflectionMethod($manager, 'canSavePost');

        return $reflected->invoke($manager, $post, $postId);
    }

    public function testTrueForARealPostTheUserCanEdit(): void
    {
        $GLOBALS['wwp_test_caps'] = [5 => true];

        $this->assertTrue($this->call(new PanelManager(), new \WP_Post(5, 'post'), 5));
    }

    public function testFalseWhenThereIsNoPost(): void
    {
        $GLOBALS['wwp_test_caps'] = [5 => true];

        $this->assertFalse($this->call(new PanelManager(), null, 5));
    }

    public function testFalseDuringAnAutosave(): void
    {
        $GLOBALS['wwp_test_caps']         = [5 => true];
        $GLOBALS['wwp_test_autosave_ids'] = [5];

        $this->assertFalse($this->call(new PanelManager(), new \WP_Post(5, 'post'), 5));
    }

    public function testFalseForARevision(): void
    {
        $GLOBALS['wwp_test_caps']         = [5 => true];
        $GLOBALS['wwp_test_revision_ids'] = [5];

        $this->assertFalse($this->call(new PanelManager(), new \WP_Post(5, 'post'), 5));
    }

    public function testFalseWhenTheUserCannotEditThePost(): void
    {
        $GLOBALS['wwp_test_caps'] = [5 => false];

        $this->assertFalse($this->call(new PanelManager(), new \WP_Post(5, 'post'), 5));
    }
}
