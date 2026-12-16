<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Scope;

use Sylius\Component\Channel\Model\ChannelInterface;

interface LayoutScopeResolverInterface
{
    public function forChannel(ChannelInterface $channel): LayoutScope;

    /** Null when no channel matches the request: the shop renders what is configured in code. */
    public function current(): ?LayoutScope;
}
