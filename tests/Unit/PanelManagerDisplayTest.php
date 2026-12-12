<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\Form\Field\InputField;
use WonderWp\Component\Form\Form;
use WonderWp\Component\Form\FormValidator;
use WonderWp\Component\Form\FormView;
use WonderWp\Component\Panel\Metabox\MetaboxInterface;
use WonderWp\Component\Panel\PanelManager;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanel;

/**
 * D5 (lot of small, no-regression fixes) and D1's consequence on registerPanel()/displayPanel().
 */
final class PanelManagerDisplayTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_add_meta_box_calls']    = [];
        $GLOBALS['wwp_test_post_meta']              = [];
        $GLOBALS['wwp_test_add_post_meta_calls']    = [];
        $GLOBALS['wwp_test_delete_post_meta_calls'] = [];
        Container::setInstance(new Container());
        Container::getInstance()['wwp.form.view'] = function () {
            return new FormView(new FormValidator());
        };
        Container::getInstance()['wwp.form.form'] = Container::getInstance()->factory(function () {
            return new Form('panel');
        });
    }

    public function testRegisterPanelForwardsContextPriorityAndCallbackArgsToAddMetaBox(): void
    {
        $panel = new PostFieldPanel('my-panel', 'Title', null, ['post'], MetaboxInterface::CONTEXT_SIDE, MetaboxInterface::PRIORITY_HIGH, ['extra' => 'arg']);

        (new PanelManager())->registerPanel($panel);

        $this->assertCount(1, $GLOBALS['wwp_test_add_meta_box_calls']);
        $call = $GLOBALS['wwp_test_add_meta_box_calls'][0];
        $this->assertSame('side', $call['context'], 'getContext() must reach add_meta_box().');
        $this->assertSame('high', $call['priority'], 'getPriority() must reach add_meta_box().');
        $this->assertSame(['extra' => 'arg'], $call['callback_args'], 'getCallbackArgs() must reach add_meta_box().');
    }

    public function testDisplayPanelDoesNotEmitATrailingFormTag(): void
    {
        $manager = new PanelManager();
        $panel   = new PostFieldPanel('my-panel', 'Title', null, ['post']);
        $panel->setFields([new InputField('subtitle')]);
        $manager->registerPanel($panel);

        $output = $this->renderDisplayPanel($manager, 'my-panel_custombox');

        $this->assertStringNotContainsString('</form>', $output, 'The admin edit screen already has its own <form>; the panel must not close it early (D5).');
    }

    private function renderDisplayPanel(PanelManager $manager, string $contextId): string
    {
        $post = new \WP_Post(1);

        ob_start();
        $manager->displayPanel($post, ['id' => $contextId]);
        return ob_get_clean();
    }
}
