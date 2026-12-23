<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Hook;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutApplier;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Locale\Context\LocaleNotFoundException;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Registry\HookablesRegistry;

/** Applies the merchant's layout (stored sections) on top of the hookables configured in code. */
final class LayoutAwareHookablesRegistry extends HookablesRegistry
{
    private const SHOP_HOOK_PREFIX = 'sylius_shop.';

    private ?LayoutProviderInterface $layoutProvider = null;

    private ?LayoutApplier $layoutApplier = null;

    private ?PreviewContext $previewContext = null;

    private ?SectionCatalogProviderInterface $catalogs = null;

    private ?LocaleContextInterface $localeContext = null;

    public function setLayout(LayoutProviderInterface $layoutProvider, LayoutApplier $layoutApplier, PreviewContext $previewContext, SectionCatalogProviderInterface $catalogs, LocaleContextInterface $localeContext): void
    {
        $this->layoutProvider = $layoutProvider;
        $this->layoutApplier = $layoutApplier;
        $this->previewContext = $previewContext;
        $this->catalogs = $catalogs;
        $this->localeContext = $localeContext;
    }

    public function getEnabledFor(string|array $hooksNames): array
    {
        $hookables = parent::getEnabledFor($hooksNames);
        $hooksNames = is_string($hooksNames) ? [$hooksNames] : $hooksNames;
        if (null === $this->layoutProvider || null === $this->layoutApplier || null === $this->catalogs || !$this->isShopHook($hooksNames)) {
            return $hookables;
        }

        return $this->layoutApplier->apply(
            $hookables,
            $hooksNames,
            $this->layoutProvider->getZone(...),
            $this->catalogs->current(),
            true === $this->previewContext?->isPreview(),
            $this->locale(),
        );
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

    /** Null shows the common texts: an error page may have no language yet. */
    private function locale(): ?string
    {
        try {
            return $this->localeContext?->getLocaleCode();
        } catch (LocaleNotFoundException) {
            return null;
        }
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
