<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\Panel\Metabox\Metabox;

final class MetaboxTest extends TestCase
{
    public function testConstructorStoresIdAndTitle(): void
    {
        $box = new Metabox('my-id', 'My title');
        $this->assertSame('my-id', $box->getId());
        $this->assertSame('My title', $box->getTitle());
    }

    /**
     * D5: getCallback() was typed to return callable, but defaults to null until setCallback()
     * is called, which raised a TypeError on the very first access of a fresh Metabox.
     */
    public function testGetCallbackReturnsNullWhenNoneWasSet(): void
    {
        $box = new Metabox('my-id', 'My title');
        $this->assertNull($box->getCallback());
    }
}
