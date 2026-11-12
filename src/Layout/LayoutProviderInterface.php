<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

interface LayoutProviderInterface
{
    /** @return array<string, array<string, SectionOverride>> indexed by hook name, then section name */
    public function getOverrides(): array;

    /** @return array<string, mixed> */
    public function getThemeSettings(): array;
}
