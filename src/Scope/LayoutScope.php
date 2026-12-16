<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Scope;

/**
 * What a stored layout belongs to. The key is opaque to whoever stores or applies layouts, so a
 * layout can depend on something else than the channel without any of them changing.
 */
final readonly class LayoutScope
{
    public function __construct(public string $key)
    {
    }
}
