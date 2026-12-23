<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Model\LocaleInterface;

final class LocalizedContentTest extends ThemeEditorTestCase
{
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

    /** @param array<string, mixed> $heading what the editor sends of the heading of a hero */
    private function saveHero(array $heading): void
    {
        $blocks = [['id' => 'heading', 'type' => 'heading', 'visible' => true] + $heading];
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->addedSection('hero_test', 'hero', [], $blocks)]);
    }

    /** @param array<string, array<string, string>> $translations of the heading of a hero, published */
    private function store(array $translations): void
    {
        /** @var LayoutStorageInterface $storage */
        $storage = self::getContainer()->get('odiseo_theme_editor.layout.storage');
        /** @var LayoutScopeResolverInterface $scopes */
        $scopes = self::getContainer()->get('odiseo_theme_editor.scope.resolver');
        $scope = $scopes->forChannel($this->channel());
        $heading = ['id' => 'heading', 'type' => 'heading', 'settings' => ['text' => 'New season'], 'translations' => $translations];

        $storage->saveDraft($scope, [self::HOME => ['order' => ['hero_test'], 'sections' => ['hero_test' => ['type' => 'hero', 'blocks' => [$heading]]]]], []);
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
