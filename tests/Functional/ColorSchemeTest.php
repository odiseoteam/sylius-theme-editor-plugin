<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Symfony\Component\DomCrawler\Crawler;

final class ColorSchemeTest extends ThemeEditorTestCase
{
    private const HEADER = 'sylius_shop.base.header';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsAdmin();
    }

    public function testAnAddedSectionUsesItsScheme(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->addedSection('promo', 'hero', ['scheme' => 'dark'], [
            ['id' => 'title', 'type' => 'heading', 'visible' => true, 'values' => ['text' => 'Night sale']],
        ])]);
        $this->publish();

        $hero = $this->shop()->filter('.te-scheme--dark')->reduce(static fn (Crawler $node): bool => str_contains($node->text(), 'Night sale'));

        self::assertCount(1, $hero);
        self::assertStringContainsString('te-scheme te-scheme--dark', (string) $hero->attr('class'));
        self::assertStringNotContainsString('background-color', (string) $hero->attr('style'));
    }

    public function testASyliusSectionIsWrapped(): void
    {
        self::assertCount(0, $this->shop()->filter('body .te-scheme'));

        $this->saveSections('home', self::HEADER, [
            $this->coreSection('top_bar'),
            ['id' => 'content', 'type' => null, 'visible' => true, 'values' => ['scheme' => 'brand']],
            $this->coreSection('navbar'),
            $this->coreSection('flashes'),
        ]);
        $this->publish();

        $wrapper = $this->shop()->filter('.te-scheme--brand');
        self::assertCount(1, $wrapper);
        self::assertSame('te-scheme te-scheme--brand', $wrapper->attr('class'));
        self::assertStringContainsString('/cart', $wrapper->html());
    }

    public function testAHomeSectionOfSyliusGetsRoomAbove(): void
    {
        $this->saveSections('home', self::HOME, [
            $this->coreSection('banner'),
            ['id' => 'latest_deals', 'type' => null, 'visible' => true, 'values' => ['scheme' => 'dark']],
            $this->coreSection('new_collection'),
            $this->coreSection('latest_products'),
        ]);
        $this->publish();

        self::assertSame('te-scheme te-scheme--dark te-scheme-section', $this->shop()->filter('.te-scheme--dark')->attr('class'));
    }

    public function testASchemeThatIsGoneIsIgnored(): void
    {
        $this->storeLive([
            self::HEADER => ['sections' => ['content' => ['settings' => ['scheme' => 'gone']]]],
            self::HOME => ['order' => ['promo', 'banner', 'latest_deals', 'new_collection', 'latest_products'], 'sections' => ['promo' => ['type' => 'hero', 'settings' => ['scheme' => 'gone']]]],
        ]);

        $crawler = $this->shop();

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('body .te-scheme'));
    }

    public function testThePreviewMarksTheWrapper(): void
    {
        $this->saveSections('home', self::HEADER, [
            $this->coreSection('top_bar'),
            ['id' => 'content', 'type' => null, 'visible' => true, 'values' => ['scheme' => 'dark']],
            $this->coreSection('navbar'),
            $this->coreSection('flashes'),
        ]);

        $this->preview('home');

        self::assertStringContainsString('<!--te-node:sylius_shop.base.header|content--><div class="te-scheme te-scheme--dark">', (string) $this->client->getResponse()->getContent());
    }

    public function testTheEditorOffersTheSchemes(): void
    {
        /** @var array{groups: list<array{nodes: list<array{id: string, fields: list<array{name: string, type: string, options?: array<string, string>}>}>}>} $state */
        $state = $this->state('home');
        $header = $state['groups'][0]['nodes'];
        $content = array_values(array_filter($header, static fn (array $node): bool => 'content' === $node['id']))[0];
        $scheme = array_values(array_filter($content['fields'], static fn (array $field): bool => 'scheme' === $field['name']))[0];

        self::assertSame('color_scheme', $scheme['type']);
        self::assertSame(['default' => 'Shop', 'soft' => 'Soft', 'dark' => 'Dark', 'brand' => 'Brand'], $scheme['options'] ?? null);
    }

    /** @param array<string, array<string, mixed>> $documents what is published, as it is stored */
    private function storeLive(array $documents): void
    {
        $container = static::getContainer();
        /** @var LayoutStorageInterface $storage */
        $storage = $container->get('odiseo_theme_editor.layout.storage');
        /** @var LayoutScopeResolverInterface $scopes */
        $scopes = $container->get('odiseo_theme_editor.scope.resolver');
        /** @var ChannelRepositoryInterface<ChannelInterface> $channels */
        $channels = $container->get('sylius.repository.channel');

        foreach ($channels->findBy(['enabled' => true]) as $channel) {
            $scope = $scopes->forChannel($channel);
            $storage->saveDraft($scope, $documents, array_map(DocumentRevision::of(...), $storage->working($scope)));
            $storage->publish($scope, []);
        }
    }
}
