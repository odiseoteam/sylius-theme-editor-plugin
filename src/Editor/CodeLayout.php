<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Hook\LayoutAwareHookablesRegistry;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Registry\HookablesRegistry;

/** The hookables configured in code, before any stored layout is applied. */
final class CodeLayout
{
    public function __construct(private readonly HookablesRegistry $registry)
    {
    }

    /** @return array<AbstractHookable> in render order */
    public function hookables(string $hook): array
    {
        if (!in_array($hook, $this->registry->getHookNames(), true)) {
            return [];
        }

        return $this->registry instanceof LayoutAwareHookablesRegistry
            ? $this->registry->getCodeEnabledFor($hook)
            : $this->registry->getEnabledFor($hook);
    }

    /** @return list<string> */
    public function names(string $hook): array
    {
        return array_values(array_map(static fn (AbstractHookable $hookable): string => $hookable->name, $this->hookables($hook)));
    }
}
