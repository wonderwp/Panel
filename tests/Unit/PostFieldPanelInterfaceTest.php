<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\Panel\PanelManager;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanel;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanelInterface;

/**
 * D1: PostFieldPanel has every method PostFieldPanelInterface requires, but forgot to
 * declare it. PanelManager::registerPanel() type-hints the interface, so the obvious way
 * to create a panel (new PostFieldPanel(...)) is rejected with a TypeError.
 */
final class PostFieldPanelInterfaceTest extends TestCase
{
    public function testPostFieldPanelDeclaresTheInterface(): void
    {
        $this->assertInstanceOf(PostFieldPanelInterface::class, new PostFieldPanel());
    }

    public function testRegisterPanelAcceptsAPlainPostFieldPanel(): void
    {
        $manager = new PanelManager();
        $panel   = new PostFieldPanel('id', 'Title', null, ['post']);

        $manager->registerPanel($panel);

        $this->assertSame($panel, $manager->getPanel('id'));
    }
}
