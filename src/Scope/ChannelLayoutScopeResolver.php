<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Scope;

use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Channel\Model\ChannelInterface;

/** One layout per channel. */
final class ChannelLayoutScopeResolver implements LayoutScopeResolverInterface
{
    public function __construct(private readonly ChannelContextInterface $channelContext)
    {
    }

    public function forChannel(ChannelInterface $channel): LayoutScope
    {
        return new LayoutScope('channel:' . $channel->getCode());
    }

    public function current(): ?LayoutScope
    {
        try {
            return $this->forChannel($this->channelContext->getChannel());
        } catch (ChannelNotFoundException) {
            return null;
        }
    }
}
