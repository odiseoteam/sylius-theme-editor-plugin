<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Scope;

use Odiseo\SyliusThemeEditorPlugin\Scope\ChannelLayoutScopeResolver;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Channel\Model\Channel;

final class ChannelLayoutScopeResolverTest extends TestCase
{
    public function testTheKeyNamesTheChannel(): void
    {
        $channel = new Channel();
        $channel->setCode('FASHION_WEB');
        $context = $this->createStub(ChannelContextInterface::class);
        $context->method('getChannel')->willReturn($channel);

        $resolver = new ChannelLayoutScopeResolver($context);

        self::assertSame('channel:FASHION_WEB', $resolver->forChannel($channel)->key);
        self::assertSame('channel:FASHION_WEB', $resolver->current()?->key);
    }

    public function testNoChannelMeansNoScope(): void
    {
        $context = $this->createStub(ChannelContextInterface::class);
        $context->method('getChannel')->willThrowException(new ChannelNotFoundException());

        self::assertNull((new ChannelLayoutScopeResolver($context))->current());
    }
}
