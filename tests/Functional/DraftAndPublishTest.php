<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

final class DraftAndPublishTest extends ThemeEditorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsAdmin();
    }

    public function testAnUntouchedShopRendersWhatIsConfiguredInCode(): void
    {
        $this->preview('home');

        self::assertSame(['banner', 'latest_deals', 'new_collection', 'latest_products'], $this->renderedSections(self::HOME));
    }

    public function testADraftIsVisibleInThePreviewAndNotInTheShop(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Draft only')]);
        self::assertResponseIsSuccessful();

        $this->preview('home');
        self::assertSelectorTextContains('body', 'Draft only');

        $this->shop();
        self::assertSelectorTextNotContains('body', 'Draft only');
    }

    public function testPublishingShowsItInTheShop(): void
    {
        $this->saveSections('home', self::HOME, [$this->hero('Now for everyone'), ...$this->homeSections()]);
        $this->publish();
        self::assertResponseIsSuccessful();

        $this->shop();
        self::assertSelectorTextContains('body', 'Now for everyone');
        self::assertFalse($this->state('home')['hasDraft']);
    }

    public function testDiscardingForgetsIt(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Never mind')]);
        $this->discard();
        self::assertResponseIsSuccessful();

        $this->preview('home');
        self::assertSelectorTextNotContains('body', 'Never mind');
        self::assertFalse($this->state('home')['hasDraft']);
    }

    public function testACoreSectionCanBeHiddenAndMoved(): void
    {
        $this->saveSections('home', self::HOME, [
            $this->coreSection('latest_products'),
            $this->coreSection('banner'),
            $this->coreSection('latest_deals'),
            $this->coreSection('new_collection', visible: false),
        ]);

        $this->preview('home');

        self::assertSame(['latest_products', 'banner', 'latest_deals'], $this->renderedSections(self::HOME));
    }

    public function testThemeColorReachesTheShopStyles(): void
    {
        $this->saveTheme(['primary' => '#d6336c']);
        $this->shop();
        self::assertStringNotContainsString('--bs-primary:#d6336c', (string) $this->client->getResponse()->getContent());

        $this->publish();
        $this->shop();
        self::assertStringContainsString('--bs-primary:#d6336c', (string) $this->client->getResponse()->getContent());
    }

    public function testThePublishedShopCarriesNoEditorTraces(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Published')]);
        $this->publish();

        $this->shop();

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Published', $html);
        self::assertStringNotContainsString('te-node:', $html);
        self::assertStringNotContainsString('te-hook:', $html);
        self::assertStringNotContainsString('te-overlay', $html);
        self::assertStringNotContainsString('theme-editor-preview', $html);
    }
}
