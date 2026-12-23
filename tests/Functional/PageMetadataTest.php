<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Entity\Page;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Model\LocaleInterface;
use Symfony\Component\DomCrawler\Crawler;

final class PageMetadataTest extends ThemeEditorTestCase
{
    use CreatesPagesTrait;

    private const ADDRESS = 'http://localhost/en_US/pages/about-us';

    protected function setUp(): void
    {
        parent::setUp();
        $spanish = $this->entityManager()->getRepository(LocaleInterface::class)->findOneBy(['code' => 'es_ES']);
        self::assertInstanceOf(LocaleInterface::class, $spanish);
        $this->channel()->addLocale($spanish);
        $this->entityManager()->flush();
        $this->createTranslatedPage('about_us', [
            'en_US' => ['about-us', 'About us', '<p>We make clothes.</p>'],
            'es_ES' => ['nosotros', 'Nosotros', '<p>Hacemos ropa.</p>'],
        ]);
    }

    public function testWhatIsWrittenReachesTheHead(): void
    {
        $this->describe('Clothes that last', 'Designed by us.');

        $head = $this->shop('/en_US/pages/about-us')->filter('head');

        self::assertSame('Clothes that last', $head->filter('title')->text());
        self::assertSame('Designed by us.', $this->meta($head, 'name="description"'));
        self::assertSame(self::ADDRESS, $head->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame('Clothes that last', $this->meta($head, 'property="og:title"'));
        self::assertSame('Designed by us.', $this->meta($head, 'property="og:description"'));
        self::assertSame(self::ADDRESS, $this->meta($head, 'property="og:url"'));
        self::assertSame('website', $this->meta($head, 'property="og:type"'));
        self::assertSame($this->channel()->getName(), $this->meta($head, 'property="og:site_name"'));
        self::assertSame('summary', $this->meta($head, 'name="twitter:card"'));
        self::assertCount(0, $head->filter('meta[name="robots"]'));
        self::assertCount(1, $head->filter('meta[charset]'));
    }

    public function testAPageWithoutTextsUsesItsOwn(): void
    {
        $head = $this->shop('/en_US/pages/about-us')->filter('head');

        self::assertSame('About us | ' . $this->channel()->getName(), $head->filter('title')->text());
        self::assertSame('About us', $this->meta($head, 'property="og:title"'));
        self::assertSame('We make clothes.', $this->meta($head, 'name="description"'));
    }

    public function testEachLanguagePointsToTheOther(): void
    {
        $links = [];
        foreach ($this->shop('/es_ES/pages/nosotros')->filter('head link[rel="alternate"]') as $link) {
            self::assertInstanceOf(\DOMElement::class, $link);
            $links[$link->getAttribute('hreflang')] = $link->getAttribute('href');
        }

        self::assertSame(['en-US' => self::ADDRESS, 'es-ES' => 'http://localhost/es_ES/pages/nosotros', 'x-default' => self::ADDRESS], $links);
        foreach ($links as $address) {
            $this->shop($address);
            self::assertResponseIsSuccessful();
        }
    }

    public function testAHiddenPage(): void
    {
        $page = $this->page();
        $page->setHiddenFromSearch(true);
        $this->entityManager()->flush();

        $head = $this->shop('/en_US/pages/about-us')->filter('head');

        self::assertResponseIsSuccessful();
        self::assertSame('noindex', $this->meta($head, 'name="robots"'));
        self::assertCount(0, $head->filter('link[rel="canonical"], link[rel="alternate"], script[type="application/ld+json"], meta[property="og:url"]'));
        self::assertSame('About us', $this->meta($head, 'property="og:title"'));
    }

    public function testTheStructuredDataDescribesThePage(): void
    {
        $this->describe('</script><b>Clothes & "more"', 'Diseñado acá.');

        $head = $this->shop('/en_US/pages/about-us')->filter('head');
        /** @var array<string, mixed> $data */
        $data = json_decode($head->filter('script[type="application/ld+json"]')->text(null, false), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame('WebPage', $data['@type']);
        self::assertSame('</script><b>Clothes & "more"', $data['name']);
        self::assertSame('Diseñado acá.', $data['description']);
        self::assertSame(self::ADDRESS, $data['url']);
        self::assertSame('en-US', $data['inLanguage']);
        self::assertSame(['@type' => 'Organization', 'name' => $this->channel()->getName(), 'url' => 'http://localhost/en_US/'], $data['publisher']);
        self::assertCount(0, $head->filter('b'));
    }

    public function testQuotesAndTagsAreEscapedOnce(): void
    {
        $text = 'Tom & "Jerry" <b>';
        $this->describe($text, $text);

        $head = $this->shop('/en_US/pages/about-us')->filter('head');

        self::assertSame($text, $head->filter('title')->text());
        self::assertSame($text, $this->meta($head, 'name="description"'));
        self::assertSame($text, $this->meta($head, 'property="og:title"'));
    }

    public function testThePreviewKeepsItsAddressClean(): void
    {
        $this->signInAsAdmin();

        $head = $this->preview('content_page')->filter('head');

        self::assertResponseIsSuccessful();
        self::assertSame(self::ADDRESS, $head->filter('link[rel="canonical"]')->attr('href'));
        self::assertStringContainsString('te-hook:sylius_shop.theme_editor_page.show.content', (string) $this->client->getResponse()->getContent());
    }

    public function testOtherPagesAreUntouched(): void
    {
        $head = $this->shop()->filter('head');

        self::assertCount(0, $head->filter('link[rel="canonical"], meta[name="description"], script[type="application/ld+json"]'));
    }

    private function describe(string $title, string $description): void
    {
        $translation = $this->page()->getTranslation('en_US');
        $translation->setMetaTitle($title);
        $translation->setMetaDescription($description);
        $this->entityManager()->flush();
    }

    private function meta(Crawler $head, string $attribute): ?string
    {
        return $head->filter(sprintf('meta[%s]', $attribute))->attr('content');
    }

    private function page(): Page
    {
        $page = $this->entityManager()->getRepository(Page::class)->findOneBy(['code' => 'about_us']);
        self::assertInstanceOf(Page::class, $page);

        return $page;
    }

    private function channel(): ChannelInterface
    {
        $channel = $this->entityManager()->getRepository(ChannelInterface::class)->findOneBy(['enabled' => true]);
        self::assertInstanceOf(ChannelInterface::class, $channel);

        return $channel;
    }
}
