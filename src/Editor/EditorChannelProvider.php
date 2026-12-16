<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;

/** The channels a merchant can edit. */
final class EditorChannelProvider
{
    /** @param ChannelRepositoryInterface<ChannelInterface> $channelRepository */
    public function __construct(private readonly ChannelRepositoryInterface $channelRepository)
    {
    }

    /** @return list<ChannelInterface> the enabled ones */
    public function all(): array
    {
        return $this->channelRepository->findBy(['enabled' => true], ['id' => 'ASC']);
    }

    /** The first one without a code. Never another one than asked: a draft would end up in the wrong shop. */
    public function get(?string $code): ?ChannelInterface
    {
        foreach ($this->all() as $channel) {
            if (null === $code || $code === $channel->getCode()) {
                return $channel;
            }
        }

        return null;
    }
}
