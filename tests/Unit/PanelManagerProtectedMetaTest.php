<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\Panel\PanelManager;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanel;

/**
 * PANEL-002 defense in depth: meta keys owned by a panel are hidden from the Custom Fields
 * box (and refused by add_meta()/XML-RPC), so a Contributor can no longer write a crafted
 * serialized value through that other channel in the first place.
 */
final class PanelManagerProtectedMetaTest extends TestCase
{
    private function registeredManager(): PanelManager
    {
        $manager = new PanelManager();
        $panel   = new PostFieldPanel('seopanel', 'SEO', null, ['post']);
        $panel->setFields([
            new \WonderWp\Component\Form\Field\InputField('subtitle'),
            new \WonderWp\Component\Form\Field\InputField('hreflangpanel[en_IE]', null, [
                'inputAttributes' => ['name' => 'hreflangpanel[en_IE]'],
            ]),
        ]);
        $manager->registerPanel($panel);

        return $manager;
    }

    public function testFieldNameIsProtected(): void
    {
        $manager = $this->registeredManager();
        $this->assertTrue($manager->protectPanelMetaKeys(false, 'subtitle', 'post'));
    }

    public function testComposedFieldIndexIsProtected(): void
    {
        $manager = $this->registeredManager();
        $this->assertTrue($manager->protectPanelMetaKeys(false, 'hreflangpanel', 'post'));
    }

    public function testPanelIdItselfIsProtected(): void
    {
        $manager = $this->registeredManager();
        $this->assertTrue($manager->protectPanelMetaKeys(false, 'seopanel', 'post'));
    }

    public function testUnrelatedKeyIsNotProtected(): void
    {
        $manager = $this->registeredManager();
        $this->assertFalse($manager->protectPanelMetaKeys(false, 'other', 'post'));
    }

    public function testAlreadyProtectedKeyStaysProtected(): void
    {
        $manager = $this->registeredManager();
        $this->assertTrue($manager->protectPanelMetaKeys(true, 'other', 'post'));
    }

    public function testNonPostMetaTypeIsLeftAlone(): void
    {
        $manager = $this->registeredManager();
        $this->assertFalse($manager->protectPanelMetaKeys(false, 'subtitle', 'user'));
    }
}
