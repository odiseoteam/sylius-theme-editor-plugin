<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Content;

use Odiseo\SyliusThemeEditorPlugin\Content\PageMetadata;
use Odiseo\SyliusThemeEditorPlugin\Content\PageMetadataBuilder;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Entity\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\ShopBundle\Router\LocaleStrippingRouter;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Locale\Model\Locale;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

final class PageMetadataBuilderTest extends TestCase
{
    public function testWhatIsWrittenWins(): void
    {
        $page = $this->page(['en_US' => 'about-us']);
        $page->getTranslation('en_US')->setMetaTitle('Clothes that last');
        $page->getTranslation('en_US')->setMetaDescription('Designed by us.');

        $metadata = $this->build($page);

        self::assertSame('Clothes that last', $metadata->title);
        self::assertSame('Designed by us.', $metadata->description);
    }

    public function testAPageWithoutTextsUsesItsOwn(): void
    {
        $metadata = $this->build($this->page(['en_US' => 'about-us'], '<p>We make clothes.</p>'));

        self::assertSame('Title in en_US', $metadata->title);
        self::assertSame('We make clothes.', $metadata->description);
        self::assertSame('https://shop.test/en_US/pages/about-us', $metadata->url);
    }

    #[DataProvider('bodies')]
    public function testTheDescriptionComesFromTheBody(string $body, ?string $expected): void
    {
        self::assertSame($expected, $this->build($this->page(['en_US' => 'about-us'], $body))->description);
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function bodies(): iterable
    {
        yield 'blocks that touch' => ['<h3>Delivery</h3><ul><li><strong>Standard:</strong> 3 days</li><li>Express<ul><li>Next day</li></ul></li></ul>', 'Delivery Standard: 3 days Express Next day'];
        yield 'plain text' => ["Orders leave\nthe same day.\n\nAlways.", 'Orders leave the same day. Always.'];
        yield 'entities' => ['<p>&amp; more, 3 &lt; 5&nbsp;days</p>', '& more, 3 < 5 days'];
        yield 'nothing' => ['', null];
        yield 'only markup' => ['<p> </p><script>alert(1)</script>', null];
        yield 'cut at a word' => ['<p>' . str_repeat('clothes ', 40) . '</p>', rtrim(str_repeat('clothes ', 20)) . '…'];
        yield 'cut in the middle of a word' => ['<p>a ' . str_repeat('clothes ', 40) . '</p>', 'a ' . rtrim(str_repeat('clothes ', 19)) . '…'];
        yield 'no spaces' => ['<p>' . str_repeat('ñ', 300) . '</p>', str_repeat('ñ', 159) . '…'];
        yield 'a short word before a long one' => ['<p>A ' . str_repeat('ñ', 300) . '</p>', 'A ' . str_repeat('ñ', 157) . '…'];
        yield 'exactly what fits' => ['<p>' . str_repeat('a', 160) . '</p>', str_repeat('a', 160)];
    }

    public function testEachLanguageOfTheChannelHasItsAddress(): void
    {
        $page = $this->page(['en_US' => 'about-us', 'es_ES' => 'nosotros', 'fr_FR' => 'a-propos', 'zh_Hans_CN' => 'guanyu']);

        self::assertSame([
            'en-US' => 'https://shop.test/en_US/pages/about-us',
            'es-ES' => 'https://shop.test/es_ES/pages/nosotros',
            'zh-Hans-CN' => 'https://shop.test/zh_Hans_CN/pages/guanyu',
            'x-default' => 'https://shop.test/en_US/pages/about-us',
        ], $this->build($page, ['en_US', 'es_ES', 'zh_Hans_CN'])->alternates);
    }

    public function testThereIsNoDefaultWhenThePageLacksIt(): void
    {
        $page = $this->page(['es_ES' => 'nosotros', 'fr_FR' => 'a-propos']);

        self::assertSame(['es-ES', 'fr-FR'], array_keys($this->build($page, ['en_US', 'es_ES', 'fr_FR'], 'es_ES')->alternates));
    }

    public function testOneLanguageHasNoAlternatives(): void
    {
        $page = $this->page(['en_US' => 'about-us', 'es_ES' => null]);

        self::assertSame([], $this->build($page, ['en_US', 'es_ES'])->alternates);
    }

    public function testLanguagesThatShareTheAddressAreNotAlternatives(): void
    {
        $page = $this->page(['en_US' => 'about-us', 'es_ES' => 'nosotros']);

        $metadata = $this->build($page, ['en_US', 'es_ES'], path: '/pages/{slug}');

        self::assertSame([], $metadata->alternates);
        self::assertSame('https://shop.test/pages/about-us', $metadata->url);
    }

    /** That mode takes the language out of the address as text: "en" leaves the end of "en_GB" behind. */
    public function testALanguageThatStartsLikeAnotherDoesNotInventAnAddress(): void
    {
        $page = $this->page(['en' => 'about-us', 'en_GB' => 'about-us']);

        self::assertSame([], $this->build($page, ['en', 'en_GB'], path: '/pages/{slug}', inSession: true)->alternates);
        self::assertSame([], $this->build($page, ['en', 'en_GB'], 'en_GB', '/pages/{slug}', inSession: true)->alternates);
    }

    public function testAnEmptyTextCountsAsNotWritten(): void
    {
        $page = $this->page(['en_US' => 'about-us'], '<p>We make clothes.</p>');
        $page->getTranslation('en_US')->setMetaTitle('');
        $page->getTranslation('en_US')->setMetaDescription('');

        self::assertSame('Title in en_US', $this->build($page)->title);
        self::assertSame('We make clothes.', $this->build($page)->description);
    }

    public function testAHiddenPageSaysNothingElse(): void
    {
        $page = $this->page(['en_US' => 'about-us', 'es_ES' => 'nosotros'], '<p>Text</p>');
        $page->setHiddenFromSearch(true);

        $metadata = $this->build($page, ['en_US', 'es_ES']);

        self::assertNull($metadata->url);
        self::assertSame([], $metadata->alternates);
        self::assertNull($metadata->structuredData);
    }

    public function testTheStructuredData(): void
    {
        $page = $this->page(['en_US' => 'about-us'], '<p>We make clothes.</p>');
        $page->setCreatedAt(new \DateTime('2026-01-02 03:04:05 UTC'));

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => 'Title in en_US',
            'description' => 'We make clothes.',
            'url' => 'https://shop.test/en_US/pages/about-us',
            'inLanguage' => 'en-US',
            'datePublished' => '2026-01-02T03:04:05+00:00',
            'dateModified' => '2026-01-02T03:04:05+00:00',
            'isPartOf' => ['@type' => 'WebSite', 'name' => 'Saltline', 'url' => 'https://shop.test/en_US/'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Saltline', 'url' => 'https://shop.test/en_US/'],
        ], $this->build($page)->structuredData);

        $page->setUpdatedAt(new \DateTime('2026-02-03 00:00:00 UTC'));
        self::assertSame('2026-02-03T00:00:00+00:00', $this->build($page)->structuredData['dateModified'] ?? null);
    }

    public function testThereIsNoDescriptionToInvent(): void
    {
        self::assertArrayNotHasKey('description', $this->build($this->page(['en_US' => 'about-us']))->structuredData ?? []);
    }

    /** @param list<string> $locales the ones of the channel, the default one first */
    private function build(Page $page, array $locales = ['en_US'], ?string $current = null, string $path = '/{_locale}/pages/{slug}', bool $inSession = false): PageMetadata
    {
        $current ??= $locales[0];
        $channel = new Channel();
        $channel->setName('Saltline');
        foreach ($locales as $position => $code) {
            $locale = new Locale();
            $locale->setCode($code);
            $channel->addLocale($locale);
            if (0 === $position) {
                $channel->setDefaultLocale($locale);
            }
        }
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);
        $localeContext = $this->createStub(LocaleContextInterface::class);
        $localeContext->method('getLocaleCode')->willReturn($current);

        $routes = new RouteCollection();
        $routes->add('odiseo_theme_editor_shop_page_show', new Route($path));
        $routes->add('sylius_shop_homepage', new Route('/{_locale}/'));
        $context = new RequestContext(host: 'shop.test', scheme: 'https');
        $context->setParameter('_locale', $current);

        $urlGenerator = new UrlGenerator($routes, $context);
        if ($inSession) {
            $router = $this->createStub(RouterInterface::class);
            $router->method('generate')->willReturnCallback($urlGenerator->generate(...));
            $urlGenerator = new LocaleStrippingRouter($router, $localeContext);
        }

        return (new PageMetadataBuilder(new RichTextSanitizer(), $urlGenerator, $channelContext, $localeContext))->build($page);
    }

    /** @param array<string, string|null> $slugs by language */
    private function page(array $slugs, string $content = ''): Page
    {
        $page = new Page();
        foreach ($slugs as $locale => $slug) {
            $page->setCurrentLocale($locale);
            $page->setFallbackLocale($locale);
            $translation = $page->getTranslation();
            $translation->setTitle('Title in ' . $locale);
            $translation->setSlug($slug);
            $translation->setContent($content);
        }

        return $page;
    }
}
