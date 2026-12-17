<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\Form\Field\EditorField;
use WonderWp\Component\Form\Field\InputField;
use WonderWp\Component\Form\Field\TextAreaField;
use WonderWp\Component\HttpFoundation\Request;
use WonderWp\Component\Panel\PanelManager;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanel;

/**
 * PANEL-004: every value of the edit screen's form -- the post content included -- used to be
 * passed through the generic Sanitizer::sanitizeData(), which guesses a value's type from its
 * shape. A leading-zero postcode lost its zero, a negative number lost its sign, a textarea's
 * line breaks were flattened, and an extreme number crashed the save. Each panel field must
 * instead be sanitized according to its own field type.
 */
final class PanelManagerSanitizeTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_post_meta']              = [];
        $GLOBALS['wwp_test_add_post_meta_calls']    = [];
        $GLOBALS['wwp_test_delete_post_meta_calls'] = [];
        $GLOBALS['wwp_test_caps']                   = [5 => true];
        $GLOBALS['wwp_test_posts']                  = [5 => new \WP_Post(5, 'post')];
        $GLOBALS['wwp_test_autosave_ids']           = [];
        $GLOBALS['wwp_test_revision_ids']           = [];
        Request::setInstance(Request::buildInstance());
        Container::setInstance(new Container());
    }

    private function registerPanelWithFields(string $id, array $fields): PanelManager
    {
        $manager = new PanelManager();
        $panel   = new PostFieldPanel($id, 'Title', null, ['post']);
        $panel->setFields($fields);
        $manager->registerPanel($panel);

        return $manager;
    }

    private function validNonceFieldFor(string $panelId, int $postId): array
    {
        return ['_wwp_panel_nonce_' . $panelId => 'n-wwp_panel_save_' . $panelId . '_' . $postId];
    }

    public function testTextAreaFieldKeepsLineBreaks(): void
    {
        $manager = $this->registerPanelWithFields('p1', [new TextAreaField('notes')]);

        Request::getInstance()->request->replace(array_merge(
            ['notes' => "l1\nl2"],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertCount(1, $GLOBALS['wwp_test_add_post_meta_calls']);
        $this->assertSame("l1\nl2", $GLOBALS['wwp_test_add_post_meta_calls'][0]['value']);
    }

    public function testInputFieldKeepsALeadingZeroAsAString(): void
    {
        $manager = $this->registerPanelWithFields('p1', [new InputField('zip')]);

        Request::getInstance()->request->replace(array_merge(
            ['zip' => '01234'],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        $this->assertCount(1, $GLOBALS['wwp_test_add_post_meta_calls']);
        $this->assertSame('01234', $GLOBALS['wwp_test_add_post_meta_calls'][0]['value']);
    }

    public function testAKeyThatIsNotAFieldIsNeverStored(): void
    {
        $manager = $this->registerPanelWithFields('p1', [new InputField('subtitle')]);

        Request::getInstance()->request->replace(array_merge(
            ['subtitle' => 'value', 'content' => '<p>whole post content</p>'],
            $this->validNonceFieldFor('p1', 5)
        ));

        $manager->savePanels(5, $GLOBALS['wwp_test_posts'][5]);

        foreach ($GLOBALS['wwp_test_add_post_meta_calls'] as $call) {
            $this->assertNotSame('content', $call['key'], 'A key the panel does not declare a field for must never be written.');
        }
    }

    public function testSanitizeFieldValueRoutesByFieldType(): void
    {
        $manager   = new PanelManager();
        $reflected = new \ReflectionMethod($manager, 'sanitizeFieldValue');

        $this->assertSame("l1\nl2", $reflected->invoke($manager, new TextAreaField('notes'), "l1\nl2"));
        $this->assertSame('<p>kept</p>', $reflected->invoke($manager, new EditorField('body', ''), '<p>kept</p>'));
        $this->assertSame(
            ['a' => 'x', 'b' => 'y'],
            $reflected->invoke($manager, new InputField('f'), ['a' => 'x', 'b' => 'y'])
        );
        $this->assertNull($reflected->invoke($manager, new InputField('f'), new \stdClass()));
    }
}
