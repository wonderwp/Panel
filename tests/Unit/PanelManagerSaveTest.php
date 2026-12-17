<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\Form\Field\CheckBoxesField;
use WonderWp\Component\Form\Field\FieldInterface;
use WonderWp\Component\Form\Field\InputField;
use WonderWp\Component\HttpFoundation\Request;
use WonderWp\Component\Panel\PanelManager;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanel;

/**
 * PANEL-001 / PANEL-006: savePanels() must check edit_post on whichever post id it actually
 * resolves (hook-supplied or, for the legacy zero-argument call, read from the request), and
 * must only touch a panel's fields when that panel's own nonce was submitted and is valid.
 */
final class PanelManagerSaveTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_post_meta']              = [];
        $GLOBALS['wwp_test_add_post_meta_calls']    = [];
        $GLOBALS['wwp_test_delete_post_meta_calls'] = [];
        $GLOBALS['wwp_test_caps']                   = [];
        $GLOBALS['wwp_test_posts']                  = [];
        $GLOBALS['wwp_test_autosave_ids']           = [];
        $GLOBALS['wwp_test_revision_ids']           = [];
        Request::setInstance(Request::buildInstance());
        Container::setInstance(new Container());
    }

    private function registerPanel(PanelManager $manager, string $id, array $fieldNames, array $screens = ['post']): void
    {
        $panel = new PostFieldPanel($id, 'Title', null, $screens);
        $panel->setFields(array_map(static fn ($name) => new InputField($name), $fieldNames));
        $manager->registerPanel($panel);
    }

    private function registerPanelWithFields(string $id, array $fields, array $screens = ['post']): PanelManager
    {
        $manager = new PanelManager();
        $panel   = new PostFieldPanel($id, 'Title', null, $screens);
        $panel->setFields($fields);
        $manager->registerPanel($panel);

        return $manager;
    }

    private function validNonceFieldFor(string $panelId, int $postId): array
    {
        return ['_wwp_panel_nonce_' . $panelId => 'n-wwp_panel_save_' . $panelId . '_' . $postId];
    }

    public function testWithoutEditPostCapabilityOnTheHookIdNothingHappens(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = false; // no edit_post on this post

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_type' => 'post', 'subtitle' => 'hacked'],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertSame([], $GLOBALS['wwp_test_add_post_meta_calls']);
        $this->assertSame([], $GLOBALS['wwp_test_delete_post_meta_calls']);
    }

    public function testABodyPostIdDifferentFromTheHookIdIsIgnored(): void
    {
        $GLOBALS['wwp_test_posts'][5]  = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]   = true;
        $GLOBALS['wwp_test_posts'][99] = new \WP_Post(99, 'post');
        $GLOBALS['wwp_test_caps'][99]  = false; // the Contributor cannot edit post 99

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_ID' => 99, 'post_type' => 'post', 'subtitle' => 'value'],
            $this->validNonceFieldFor('p1', 5)
        ));

        // WordPress's save_post hook passes 5 (the post actually being saved); the request body
        // claims 99 (an IDOR attempt). The write must follow the hook's id, not the body's.
        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertNotEmpty($GLOBALS['wwp_test_add_post_meta_calls']);
        foreach ($GLOBALS['wwp_test_add_post_meta_calls'] as $call) {
            $this->assertSame(5, $call['post_id']);
        }
    }

    public function testMissingNonceWritesNothing(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(['post_type' => 'post', 'subtitle' => 'value']);

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertSame([], $GLOBALS['wwp_test_delete_post_meta_calls']);
        $this->assertSame([], $GLOBALS['wwp_test_add_post_meta_calls']);
    }

    public function testInvalidNonceWritesNothing(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace([
            'post_type' => 'post',
            'subtitle' => 'value',
            '_wwp_panel_nonce_p1' => 'not-a-valid-nonce',
        ]);

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertSame([], $GLOBALS['wwp_test_delete_post_meta_calls']);
        $this->assertSame([], $GLOBALS['wwp_test_add_post_meta_calls']);
    }

    public function testNonceValidForAnotherPostWritesNothing(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_type' => 'post', 'subtitle' => 'value'],
            $this->validNonceFieldFor('p1', 123) // nonce proves the panel was shown for post 123, not 5
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertSame([], $GLOBALS['wwp_test_delete_post_meta_calls']);
        $this->assertSame([], $GLOBALS['wwp_test_add_post_meta_calls']);
    }

    public function testValidNonceDeletesThenWritesTheFields(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_type' => 'post', 'subtitle' => 'New value'],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertSame([['post_id' => 5, 'key' => 'subtitle']], $GLOBALS['wwp_test_delete_post_meta_calls']);
        $this->assertCount(1, $GLOBALS['wwp_test_add_post_meta_calls']);
        $this->assertSame('subtitle', $GLOBALS['wwp_test_add_post_meta_calls'][0]['key']);
        $this->assertSame('New value', $GLOBALS['wwp_test_add_post_meta_calls'][0]['value']);
    }

    public function testRevisionIdIsIgnored(): void
    {
        $GLOBALS['wwp_test_posts'][5]      = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]       = true;
        $GLOBALS['wwp_test_revision_ids']  = [5];

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_type' => 'post', 'subtitle' => 'value'],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertSame([], $GLOBALS['wwp_test_add_post_meta_calls']);
    }

    /**
     * The real caller in production (WwpAdminChangerService::savePanels(), wonderwp-plugin-core,
     * 22 sites / 81 custom-fields classes) calls savePanels() with zero arguments. This is the
     * test that would have caught the first draft's regression (see panel.md, PANEL-001).
     */
    public function testLegacyZeroArgumentCallStillSavesFieldsWhenAuthorized(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_ID' => 5, 'post_type' => 'post', 'subtitle' => 'value'],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(); // exactly how WwpAdminChangerService::savePanels() calls it today

        $this->assertCount(1, $GLOBALS['wwp_test_add_post_meta_calls']);
        $this->assertSame(5, $GLOBALS['wwp_test_add_post_meta_calls'][0]['post_id']);
        $this->assertSame('value', $GLOBALS['wwp_test_add_post_meta_calls'][0]['value']);
    }

    public function testLegacyZeroArgumentCallWithoutEditPostCapabilityWritesNothing(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = false; // a Contributor who can't edit post 5

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_ID' => 5, 'post_type' => 'post', 'subtitle' => 'value'],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels();

        $this->assertSame([], $GLOBALS['wwp_test_add_post_meta_calls']);
    }

    public function testPostTypeSentAsAnArrayDoesNotThrow(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = new PanelManager();
        $this->registerPanel($manager, 'p1', ['subtitle']);

        Request::getInstance()->request->replace(array_merge(
            ['post_type' => ['post', 'page'], 'subtitle' => 'value'], // malformed on purpose (PANEL-006)
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertTrue(true, 'savePanels() must not throw on a malformed post_type.');
    }

    /**
     * PANEL-003: a single-value field (InputField) must never store a structure. Without this,
     * an array value renders back through FormView as JSON inside value="...", whose quotes
     * break out of the HTML attribute (see panel.md, PANEL-003).
     */
    public function testArrayIsRejectedForSingleValueField(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = $this->registerPanelWithFields('p1', [new InputField('subtitle')]);

        Request::getInstance()->request->replace(array_merge(
            ['subtitle' => ['a' => '1', 'b' => '2']],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertSame([], $GLOBALS['wwp_test_add_post_meta_calls'], 'An array submitted for a single-value field must not be stored.');
    }

    /**
     * A field whose value is legitimately an array (CheckBoxesField) must keep working.
     */
    public function testArrayIsAcceptedForCheckBoxesField(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $manager = $this->registerPanelWithFields('p1', [new CheckBoxesField('choices')]);

        Request::getInstance()->request->replace(array_merge(
            ['choices' => ['a' => '1', 'b' => '2']],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertCount(1, $GLOBALS['wwp_test_add_post_meta_calls']);
        $this->assertSame('choices', $GLOBALS['wwp_test_add_post_meta_calls'][0]['key']);
        $this->assertSame(['a' => '1', 'b' => '2'], json_decode($GLOBALS['wwp_test_add_post_meta_calls'][0]['value'], true));
    }

    /**
     * PANEL-003: for a composed field (hreflangpanel[en_IE]), only the sub-keys the panel
     * actually declares a field for must be stored -- not every key the request happened to
     * send under that index.
     */
    public function testComposedValueKeepsDeclaredKeysOnly(): void
    {
        $GLOBALS['wwp_test_posts'][5] = new \WP_Post(5, 'post');
        $GLOBALS['wwp_test_caps'][5]  = true;

        $field = new InputField('hreflangpanel[en_IE]', null, [
            'inputAttributes' => ['name' => 'hreflangpanel[en_IE]'],
        ]);
        $manager = $this->registerPanelWithFields('p1', [$field]);

        Request::getInstance()->request->replace(array_merge(
            ['hreflangpanel' => ['en_IE' => 'x', 'autre' => 'y']],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $composedCall = null;
        foreach ($GLOBALS['wwp_test_add_post_meta_calls'] as $call) {
            if ($call['key'] === 'hreflangpanel') {
                $composedCall = $call;
            }
        }
        $this->assertNotNull($composedCall, 'The composed meta "hreflangpanel" must be written.');
        $this->assertSame(['en_IE' => 'x'], json_decode($composedCall['value'], true), 'Only the declared sub-key (en_IE) must be kept, not "autre".');
    }
}
