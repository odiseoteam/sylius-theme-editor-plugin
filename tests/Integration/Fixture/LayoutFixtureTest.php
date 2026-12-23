<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Fixture;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Odiseo\SyliusThemeEditorPlugin\Fixture\LayoutFixture;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Model\LocaleInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class LayoutFixtureTest extends KernelTestCase
{
    private const OPTIONS = [
        'channel' => 'FASHION_WEB',
        'theme' => ['primary' => '#0f766e'],
        'zones' => ['home' => ['order' => ['b', 'a'], 'sections' => ['a' => ['disabled' => true]]]],
        'draft_zones' => ['home' => ['order' => ['b', 'a']]],
        'images' => [],
        'locales' => [],
    ];

    private LayoutFixture $fixture;

    private LayoutStorageInterface $storage;

    private LayoutScope $scope;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $connection->executeStatement('DELETE FROM odiseo_theme_editor_layout');
        /** @var LayoutFixture $fixture */
        $fixture = self::getContainer()->get('odiseo_theme_editor.fixture.layout');
        $this->fixture = $fixture;
        /** @var LayoutStorageInterface $storage */
        $storage = self::getContainer()->get('odiseo_theme_editor.layout.storage');
        $this->storage = $storage;
        $this->scope = new LayoutScope('channel:FASHION_WEB');
    }

    public function testItPublishesTheLayoutAndLeavesTheDraftApart(): void
    {
        $this->fixture->load(self::OPTIONS);

        self::assertEquals(['home' => self::OPTIONS['zones']['home'], '@theme' => ['settings' => ['primary' => '#0f766e']]], $this->storage->live($this->scope));
        self::assertEquals(['order' => ['b', 'a']], $this->storage->working($this->scope)['home']);
        self::assertTrue($this->storage->hasDraft($this->scope));
    }

    public function testLoadingItTwiceChangesNothing(): void
    {
        $this->fixture->load(self::OPTIONS);
        $live = $this->storage->live($this->scope);
        $working = $this->storage->working($this->scope);

        $this->fixture->load(self::OPTIONS);

        self::assertEquals($live, $this->storage->live($this->scope));
        self::assertEquals($working, $this->storage->working($this->scope));
    }

    public function testWithoutAChannelEveryEnabledOneGetsIt(): void
    {
        $this->fixture->load(['channel' => null] + self::OPTIONS);

        self::assertNotSame([], $this->storage->live($this->scope));
    }

    public function testImagesAreReplacedByTheirAddress(): void
    {
        $this->fixture->load([
            'images' => ['photo' => '@SyliusShopBundle/Resources/assets/images/homepage-banner.webp'],
            'zones' => ['home' => ['sections' => ['hero' => ['type' => 'hero', 'settings' => ['image_url' => 'media:photo'], 'blocks' => [['id' => 'one', 'type' => 'image', 'settings' => ['image' => 'media:photo']]]]]]],
            'draft_zones' => [],
        ] + self::OPTIONS);

        $hero = $this->hero();
        $address = $hero->settings['image_url'];
        self::assertIsString($address);
        self::assertMatchesRegularExpression('~^/media/theme-editor/homepage-banner-[0-9a-f]{8}\.webp$~', $address);
        self::assertSame($address, $hero->blocks[0]->settings['image']);
        $directory = self::getContainer()->getParameter('sylius_core.public_dir');
        self::assertIsString($directory);
        self::assertFileExists($directory . $address);
    }

    public function testTheThemeCanUseImagesToo(): void
    {
        $this->fixture->load([
            'images' => ['logo' => '@OdiseoSyliusThemeEditorPlugin/config/app/fixtures/images/logo.svg'],
            'theme' => ['logo' => 'media:logo', 'logo_width' => 176],
        ] + self::OPTIONS);

        /** @var array{logo: string, logo_width: int} $settings */
        $settings = $this->storage->live($this->scope)['@theme']['settings'];
        self::assertMatchesRegularExpression('~^/media/theme-editor/logo-[0-9a-f]{8}\.svg$~', $settings['logo']);
        self::assertSame(176, $settings['logo_width']);
    }

    public function testItAddsTheLanguagesTheShopHasToTheChannel(): void
    {
        $default = $this->channel()->getDefaultLocale()?->getCode();
        self::assertNotNull($default);

        $this->fixture->load(['locales' => ['fr_FR', 'xx_XX']] + self::OPTIONS);
        $this->fixture->load(['locales' => ['fr_FR', 'xx_XX']] + self::OPTIONS);

        $codes = array_map(static fn (LocaleInterface $locale): ?string => $locale->getCode(), $this->channel()->getLocales()->toArray());
        self::assertSame(['fr_FR'], array_values(array_intersect($codes, ['fr_FR', 'xx_XX'])));
        self::assertContains($default, $codes);
        self::assertSame($default, $this->channel()->getDefaultLocale()?->getCode());
    }

    public function testATranslationCanHaveItsOwnImage(): void
    {
        $this->fixture->load([
            'images' => ['photo' => '@SyliusShopBundle/Resources/assets/images/homepage-banner.webp'],
            'zones' => ['home' => ['sections' => ['hero' => ['type' => 'hero', 'translations' => ['es_ES' => ['image_url' => 'media:photo']]]]]],
        ] + self::OPTIONS);

        $address = $this->hero()->translations['es_ES']['image_url'];
        self::assertIsString($address);
        self::assertStringStartsWith('/media/theme-editor/homepage-banner-', $address);
    }

    public function testAnImageThisSyliusDoesNotHaveIsLeftOut(): void
    {
        $this->fixture->load([
            'images' => ['photo' => '@SyliusShopBundle/Resources/assets/images/from-another-version.webp'],
            'zones' => ['home' => ['sections' => ['hero' => ['type' => 'hero', 'settings' => ['image_url' => 'media:photo', 'height' => 'large']]]]],
        ] + self::OPTIONS);

        self::assertSame(['height' => 'large'], $this->hero()->settings);
    }

    private function channel(): ChannelInterface
    {
        /** @var EntityManagerInterface $manager */
        $manager = self::getContainer()->get('doctrine.orm.entity_manager');
        $manager->clear();
        $channel = $manager->getRepository(ChannelInterface::class)->findOneBy(['code' => 'FASHION_WEB']);
        self::assertInstanceOf(ChannelInterface::class, $channel);

        return $channel;
    }

    private function hero(): SectionOverride
    {
        return ZoneLayout::fromDocument($this->storage->live($this->scope)['home'])->sections['hero'];
    }
}
