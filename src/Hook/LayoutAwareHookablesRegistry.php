<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Hook;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutApplier;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStats;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Registry\HookablesRegistry;

/** Applies the merchant's layout (stored sections) on top of the hookables configured in code. */
final class LayoutAwareHookablesRegistry extends HookablesRegistry
{
    private const SHOP_HOOK_PREFIX = 'sylius_shop.';

    private ?LayoutProviderInterface $layoutProvider = null;

    private ?LayoutApplier $layoutApplier = null;

    private ?LayoutStats $stats = null;

    private ?PreviewContext $previewContext = null;

    public function setLayout(LayoutProviderInterface $layoutProvider, LayoutApplier $layoutApplier, LayoutStats $stats, PreviewContext $previewContext): void
    {
        $this->previewContext = $previewContext;
        $this->layoutProvider = $layoutProvider;
        $this->layoutApplier = $layoutApplier;
        $this->stats = $stats;
    }

    public function getEnabledFor(string|array $hooksNames): array
    {
        $hookables = parent::getEnabledFor($hooksNames);
        $hooksNames = is_string($hooksNames) ? [$hooksNames] : $hooksNames;

        if (null === $this->layoutProvider || null === $this->layoutApplier || !$this->isShopHook($hooksNames)) {
            return $hookables;
        }

        $start = hrtime(true);
        $hookables = $this->layoutApplier->apply($hookables, $hooksNames, $this->layoutProvider->getOverrides(), true === $this->previewContext?->isPreview());
        $this->stats?->addHook(hrtime(true) - $start);

        return $hookables;
    }

    /**
     * Hookables as configured in code, before the stored layout is applied.
     *
     * @param string|array<string> $hooksNames
     *
     * @return array<AbstractHookable>
     */
    public function getCodeEnabledFor(string|array $hooksNames): array
    {
        return parent::getEnabledFor($hooksNames);
    }

    /** @param array<string> $hooksNames */
    private function isShopHook(array $hooksNames): bool
    {
        foreach ($hooksNames as $hookName) {
            if (str_starts_with($hookName, self::SHOP_HOOK_PREFIX)) {
                return true;
            }
        }

        return false;
    }
}
