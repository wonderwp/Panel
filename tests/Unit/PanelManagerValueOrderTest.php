<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\Form\Field\InputField;
use WonderWp\Component\Form\Form;
use WonderWp\Component\Form\FormValidator;
use WonderWp\Component\Form\FormView;
use WonderWp\Component\Panel\PanelManager;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanel;

/**
 * D3: after the 1.x -> per-field meta migration, displayPanel() still read the old,
 * whole-panel meta first. On an upgraded site, editing a field, saving, and reloading the
 * screen showed the *old* value (the new one is written, but never read back), and a field
 * given a hard-coded default in code always showed that default instead of its saved value.
 */
final class PanelManagerValueOrderTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wwp_test_post_meta'] = [];
        Container::setInstance(new Container());
        Container::getInstance()['wwp.form.view'] = function () {
            return new FormView(new FormValidator());
        };
        // Not a factory: the test reads back the same Form instance displayPanel() filled.
        Container::getInstance()['wwp.form.form'] = new Form('panel');
    }

    private function renderedFieldValue(PanelManager $manager, string $panelId, int $postId): mixed
    {
        $post = new \WP_Post($postId);
        ob_start();
        $manager->displayPanel($post, ['id' => $panelId . '_custombox']);
        ob_get_clean();

        $container = Container::getInstance();
        /** @var Form $form */
        $form = $container['wwp.form.form'];
        return $form->getField('isbn')->getValue();
    }

    public function testTheCurrentPerFieldMetaWinsOverTheStaleLegacyPanelMeta(): void
    {
        $GLOBALS['wwp_test_post_meta'][5] = [
            'isbn'         => '978-0-00-000000-0', // current value, written by the post-upgrade code
            'book_details' => 'a:1:{s:4:"isbn";s:17:"978-9-99-999999-9";}', // stale 1.x value
        ];

        $manager = new PanelManager();
        $panel   = new PostFieldPanel('book_details', 'Book', null, ['post']);
        $panel->setFields([new InputField('isbn')]);
        $manager->registerPanel($panel);

        $value = $this->renderedFieldValue($manager, 'book_details', 5);

        $this->assertSame('978-0-00-000000-0', $value, 'The current per-field meta must win over the stale legacy whole-panel value.');
    }

    public function testASavedValueWinsOverTheFieldsHardCodedDefault(): void
    {
        $GLOBALS['wwp_test_post_meta'][5] = ['isbn' => 'saved value'];

        $manager = new PanelManager();
        $panel   = new PostFieldPanel('book_details', 'Book', null, ['post']);
        $panel->setFields([new InputField('isbn', 'hard-coded default')]);
        $manager->registerPanel($panel);

        $value = $this->renderedFieldValue($manager, 'book_details', 5);

        $this->assertSame('saved value', $value, 'A saved value must win over a default given to the field in code.');
    }

    public function testTheFieldsDefaultIsUsedOnlyWhenNothingWasSaved(): void
    {
        $manager = new PanelManager();
        $panel   = new PostFieldPanel('book_details', 'Book', null, ['post']);
        $panel->setFields([new InputField('isbn', 'hard-coded default')]);
        $manager->registerPanel($panel);

        $value = $this->renderedFieldValue($manager, 'book_details', 5);

        $this->assertSame('hard-coded default', $value);
    }
}
