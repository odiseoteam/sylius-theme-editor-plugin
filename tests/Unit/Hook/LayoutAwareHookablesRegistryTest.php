<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Hook;

use Odiseo\SyliusThemeEditorPlugin\Hook\LayoutAwareHookablesRegistry;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutApplier;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewToken;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Locale\Context\LocaleNotFoundException;
use Sylius\TwigHooks\Hookable\HookableTemplate;
use Sylius\TwigHooks\Hookable\Merger\HookableMergerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class LayoutAwareHookablesRegistryTest extends TestCase
{
    public function testItAppliesTheLayoutInTheLanguageOfTheVisitor(): void
    {
        $locale = $this->createStub(LocaleContextInterface::class);
        $locale->method('getLocaleCode')->willReturn('es_ES');

        self::assertSame('Ofertas', $this->title($locale));
    }

    public function testWithoutALanguageItShowsTheCommonTexts(): void
    {
        $locale = $this->createStub(LocaleContextInterface::class);
        $locale->method('getLocaleCode')->willThrowException(new LocaleNotFoundException());

        self::assertSame('Deals', $this->title($locale));
    }

    private function title(LocaleContextInterface $locale): mixed
    {
        $layout = new ZoneLayout(sections: ['latest_deals' => new SectionOverride('latest_deals', settings: ['title' => 'Deals'], translations: ['es_ES' => ['title' => 'Ofertas']])]);
        $provider = $this->createStub(LayoutProviderInterface::class);
        $provider->method('getZone')->willReturn($layout);

        $registry = new LayoutAwareHookablesRegistry([new HookableTemplate(CatalogFactory::HOME, 'latest_deals', 'deals.html.twig')], $this->createStub(HookableMergerInterface::class));
        $registry->setLayout($provider, new LayoutApplier(), new PreviewContext(new RequestStack(), new PreviewToken('secret')), CatalogFactory::provider(), $locale);

        return $registry->getEnabledFor(CatalogFactory::HOME)[0]->configuration['title'];
    }
}
