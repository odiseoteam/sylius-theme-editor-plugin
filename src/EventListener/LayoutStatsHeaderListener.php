<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\EventListener;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStats;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

final class LayoutStatsHeaderListener
{
    public const HEADER = 'X-Theme-Editor';

    public function __construct(private readonly LayoutStats $stats)
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getResponse()->headers->set(self::HEADER, $this->stats->summary());
        }
    }
}
