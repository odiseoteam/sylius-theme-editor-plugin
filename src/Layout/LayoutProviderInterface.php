<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** The stored layout of the shop page being rendered. */
interface LayoutProviderInterface
{
    /** Null when nobody changed the hook: it renders as configured in code. */
    public function getZone(string $zone): ?ZoneLayout;

    /** @return array<string, mixed> */
    public function getThemeSettings(): array;
}
