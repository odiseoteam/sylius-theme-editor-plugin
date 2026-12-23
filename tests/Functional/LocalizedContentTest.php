<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Model\LocaleInterface;

final class LocalizedContentTest extends ThemeEditorTestCase
{
    use CreatesPagesTrait;

    private const SPANISH = 'es_ES';

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel()->addLocale($this->locale(self::SPANISH));
        $this->entityManager()->flush();
        $this->signInAsAdmin();
    }

    public function testEachLanguageShowsItsOwnTexts(): void
    {
        $this->store([self::SPANISH => ['text' => 'Nueva temporada']]);

        $this->shop('/en_US/');
        self::assertSelectorTextContains('body', 'New season');
        self::assertSelectorTextNotContains('body', 'Nueva temporada');

        $this->shop('/es_ES/');
        self::assertSelectorTextContains('body', 'Nueva temporada');
        self::assertSelectorTextNotContains('body', 'New season');
    }

    public function testALanguageWithoutTextsShowsTheCommonOnes(): void
    {
        $this->store([]);

        foreach (['/en_US/', '/es_ES/'] as $home) {
            $this->shop($home);
            self::assertSelectorTextContains('body', 'New season');
        }
    }

    public function testTheTextsOfALanguageAreSavedAndPublished(): void
    {
        $this->saveHero(['values' => ['text' => 'New season'], 'translations' => [self::SPANISH => ['text' => 'Nueva temporada']]]);
        self::assertResponseIsSuccessful();
        $this->publish();

        $this->shop('/es_ES/');
        self::assertSelectorTextContains('body', 'Nueva temporada');
        $this->shop('/en_US/');
        self::assertSelectorTextContains('body', 'New season');
    }

    public function testALanguageThatComesBackHasItsTexts(): void
    {
        $this->store([self::SPANISH => ['text' => 'Nueva temporada']]);

        $this->channel()->removeLocale($this->locale(self::SPANISH));
        $this->entityManager()->flush();
        $this->saveHero(['values' => ['text' => 'Last season']]);
        $this->publish();

        $this->channel()->addLocale($this->locale(self::SPANISH));
        $this->entityManager()->flush();
        $this->shop('/es_ES/');
        self::assertSelectorTextContains('body', 'Nueva temporada');
        $this->shop('/en_US/');
        self::assertSelectorTextContains('body', 'Last season');
    }

    public function testTheEditorKnowsTheLanguagesOfTheChannel(): void
    {
        $config = $this->editorConfig();

        self::assertSame('en_US', $config['defaultLocale']);
        self::assertIsArray($config['locales']);
        self::assertSame(['en_US', self::SPANISH], array_column($config['locales'], 'code'));
        self::assertNotContains('', array_column($config['locales'], 'name'));
    }

    public function testThePreviewIsInTheChosenLanguage(): void
    {
        $state = $this->state('home', 'locale=es_ES');

        self::assertSame('/es_ES/', $state['storeUrl']);
        foreach (['previewUrl', 'sectionPreviewUrl'] as $url) {
            self::assertIsString($state[$url]);
            self::assertStringStartsWith('/es_ES/', $state[$url]);
        }
        $this->shop('/es_ES/');
        self::assertResponseIsSuccessful();
    }

    public function testThePreviewStaysInTheLanguageAfterSaving(): void
    {
        $csrf = $this->editorConfig()['csrf'];
        self::assertIsString($csrf);

        $this->client->request('PUT', '/admin/theme-editor/home/draft?locale=es_ES', server: ['HTTP_X_CSRF_TOKEN' => $csrf, 'CONTENT_TYPE' => 'application/json'], content: '{}');

        /** @var array{preview: array{previewUrl: string}} $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('/es_ES/', $answer['preview']['previewUrl']);
    }

    public function testAnUnknownLanguageIsTheDefaultOne(): void
    {
        foreach (['', 'locale=xx_XX', 'locale=fr_FR'] as $query) {
            self::assertSame('/en_US/', $this->state('home', $query)['storeUrl']);
        }
    }

    public function testTheStateHasTheTextsOfEveryLanguage(): void
    {
        $this->store([self::SPANISH => ['text' => 'Nueva temporada']]);

        /** @var array{groups: list<array{code: string, nodes: list<array{id: string, children: list<array<string, mixed>>}>}>} $state */
        $state = $this->state('home');
        $template = array_values(array_filter($state['groups'], static fn (array $group): bool => 'template' === $group['code']))[0];
        $hero = array_values(array_filter($template['nodes'], static fn (array $node): bool => 'hero_test' === $node['id']))[0];
        $heading = $hero['children'][0];

        self::assertSame([self::SPANISH => ['text' => 'Nueva temporada']], $heading['translations']);
        self::assertSame(['text' => 'New season'], $heading['values']);
        self::assertIsArray($heading['fields']);
        self::assertSame(['text' => true, 'size' => false, 'alignment' => false], array_column($heading['fields'], 'translatable', 'name'));
    }

    public function testAnEmptyTitleHintsTheOneOfTheShopInThatLanguage(): void
    {
        // Sylius does not have this one in Spanish.
        $this->channel()->addLocale($this->locale('fr_FR'));
        $this->entityManager()->flush();

        self::assertSame('Latest deals', $this->defaultTitleOfDeals('en_US'));
        self::assertSame('Dernières offres', $this->defaultTitleOfDeals('fr_FR'));
    }

    public function testAPageThatIsNotTranslatedIsReplacedByOneThatIs(): void
    {
        $this->createTranslatedPage('both', ['en_US' => ['about-us', 'About us', ''], self::SPANISH => ['nosotros', 'Nosotros', '']]);
        $this->createPage('only_english', 'shipping', 'Shipping', '');

        self::assertSame('only_english', $this->previewed('content_page', 'resource=only_english'));
        self::assertSame('both', $this->previewed('content_page', 'resource=only_english&locale=es_ES'));

        $url = $this->state('content_page', 'locale=es_ES')['previewUrl'];
        self::assertIsString($url);
        $this->shop($url);
        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextContains('h1', 'Nosotros');
    }

    public function testAPageNobodyTranslatedHasNothingToPreview(): void
    {
        $this->createPage('only_english', 'shipping', 'Shipping', '');

        $this->client->request('GET', '/admin/theme-editor/content_page/state?locale=es_ES');

        self::assertResponseStatusCodeSame(404);
    }

    public function testACategoryThatIsNotTranslatedIsSkipped(): void
    {
        $first = $this->previewed('taxon', 'locale=es_ES');
        $this->connection()->executeStatement(
            'DELETE FROM sylius_taxon_translation WHERE locale = :locale AND translatable_id = (SELECT id FROM sylius_taxon WHERE code = :code)',
            ['locale' => self::SPANISH, 'code' => $first],
        );

        self::assertNotSame($first, $this->previewed('taxon', 'locale=es_ES'));
        self::assertSame($first, $this->previewed('taxon'));
    }

    public function testLinksAreSearchedInTheLanguageOnScreen(): void
    {
        $this->createTranslatedPage('both', ['en_US' => ['about-us', 'About us', ''], self::SPANISH => ['nosotros', 'Nosotros', '']]);
        $this->createTranslatedPage('only_spanish', [self::SPANISH => ['envios', 'Envíos', '']]);

        self::assertSame(['Nosotros'], $this->foundPages('Nosotros', self::SPANISH));
        self::assertSame(['Envíos'], $this->foundPages('Env', self::SPANISH));
        self::assertSame([], $this->foundPages('Nosotros', 'en_US'));
        self::assertSame(['About us'], $this->foundPages('About', 'xx_XX'));

        $this->client->request('GET', '/admin/theme-editor/_links?value=page:both&locale=es_ES');
        self::assertSame('{"label":"Nosotros"}', $this->client->getResponse()->getContent());
    }

    public function testTheStateSaysTheLanguageItIsIn(): void
    {
        self::assertSame(self::SPANISH, $this->state('home', 'locale=es_ES')['locale']);
        self::assertSame('en_US', $this->state('home', 'locale=xx_XX')['locale']);
    }

    public function testALinkToSomethingNotTranslatedGoesNowhere(): void
    {
        $this->createPage('only_english', 'shipping', 'Shipping', '');
        $this->store([], [['id' => 'button', 'type' => 'button', 'settings' => ['label' => 'Read more', 'link' => 'page:only_english']]]);

        self::assertSame('/en_US/pages/shipping', $this->shop('/en_US/')->selectLink('Read more')->attr('href'));
        self::assertSame('#', $this->shop('/es_ES/')->selectLink('Read more')->attr('href'));
    }

    /** @return list<string> */
    private function foundPages(string $query, string $locale): array
    {
        $this->client->request('GET', sprintf('/admin/theme-editor/_links?type=page&q=%s&locale=%s', urlencode($query), $locale));
        /** @var array{items: list<array{label: string}>} $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return array_column($answer['items'], 'label');
    }

    private function previewed(string $page, string $query = ''): string
    {
        /** @var array{code: string} $resource */
        $resource = $this->state($page, $query)['previewResource'];

        return $resource['code'];
    }

    private function defaultTitleOfDeals(string $locale): string
    {
        /** @var array{groups: list<array{nodes: list<array{id: string, defaults: array<string, string>}>}>} $state */
        $state = $this->state('home', 'locale=' . $locale);
        $nodes = array_merge(...array_column($state['groups'], 'nodes'));

        return array_column($nodes, 'defaults', 'id')['latest_deals']['title'];
    }

    /** @param array<string, mixed> $heading what the editor sends of the heading of a hero */
    private function saveHero(array $heading): void
    {
        $blocks = [['id' => 'heading', 'type' => 'heading', 'visible' => true] + $heading];
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->addedSection('hero_test', 'hero', [], $blocks)]);
    }

    /**
     * Publishes a hero.
     *
     * @param array<string, array<string, string>> $translations of its heading
     * @param list<array<string, mixed>> $blocks after the heading
     */
    private function store(array $translations, array $blocks = []): void
    {
        /** @var LayoutStorageInterface $storage */
        $storage = self::getContainer()->get('odiseo_theme_editor.layout.storage');
        /** @var LayoutScopeResolverInterface $scopes */
        $scopes = self::getContainer()->get('odiseo_theme_editor.scope.resolver');
        $scope = $scopes->forChannel($this->channel());
        $heading = ['id' => 'heading', 'type' => 'heading', 'settings' => ['text' => 'New season'], 'translations' => $translations];

        $storage->saveDraft($scope, [self::HOME => ['order' => ['hero_test'], 'sections' => ['hero_test' => ['type' => 'hero', 'blocks' => [$heading, ...$blocks]]]]], []);
        $storage->publish($scope, []);
    }

    private function channel(): ChannelInterface
    {
        $channel = $this->entityManager()->getRepository(ChannelInterface::class)->findOneBy(['enabled' => true], ['id' => 'ASC']);
        self::assertInstanceOf(ChannelInterface::class, $channel);

        return $channel;
    }

    private function locale(string $code): LocaleInterface
    {
        $locale = $this->entityManager()->getRepository(LocaleInterface::class)->findOneBy(['code' => $code]);
        self::assertInstanceOf(LocaleInterface::class, $locale);

        return $locale;
    }
}
