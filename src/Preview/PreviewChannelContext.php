<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Channel\Model\ChannelInterface;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;

/** The preview shows the channel it was opened for, whatever the host the editor runs on. */
final class PreviewChannelContext implements ChannelContextInterface
{
    /** @param ChannelRepositoryInterface<ChannelInterface> $channelRepository */
    public function __construct(
        private readonly PreviewContext $previewContext,
        private readonly ChannelRepositoryInterface $channelRepository,
    ) {
    }

    public function getChannel(): ChannelInterface
    {
        $code = $this->previewContext->getChannelCode();

        return (null === $code ? null : $this->channelRepository->findOneByCode($code)) ?? throw new ChannelNotFoundException();
    }
}
