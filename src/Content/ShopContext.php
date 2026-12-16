<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;

/** The channel and locale the editor works on: the first enabled channel and its default locale. */
final class ShopContext
{
    /** @param ChannelRepositoryInterface<ChannelInterface> $channelRepository */
    public function __construct(private readonly ChannelRepositoryInterface $channelRepository)
    {
    }

    public function getChannel(): ?ChannelInterface
    {
        $channel = $this->channelRepository->findOneBy(['enabled' => true]);

        return $channel instanceof ChannelInterface ? $channel : null;
    }

    public function getLocale(): ?string
    {
        return $this->getChannel()?->getDefaultLocale()?->getCode();
    }
}
