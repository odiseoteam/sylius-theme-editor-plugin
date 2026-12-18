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

    public function testPublishingWhatSomeoneElseDiscardedSaysSoInsteadOfPublished(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Still on my screen')]);
        /** @var array<string, string> $onScreen */
        $onScreen = $this->state('home')['revisions'];
        $this->discard();

        $response = $this->publish($onScreen);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['revisions' => [self::HOME => '']], json_decode((string) $response->getContent(), true));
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

    public function testSchemeColorsReachTheShopOncePublished(): void
    {
        $this->saveTheme(['primary' => '#0f766e', 'scheme_dark_background' => '#101820']);
        $this->publish();

        $style = $this->shop()->filter('#te-theme-style')->text();

        self::assertStringContainsString(':root{--bs-primary:#0f766e', $style);
        self::assertStringContainsString('.te-scheme--dark{--bs-body-bg:#101820', $style);
    }

    public function testTheEditorDescribesEachScheme(): void
    {
        $this->saveTheme(['scheme_dark_text' => '#eeeeee']);

        /** @var array{schemes: list<array{code: string, label: string, colors: array<string, string>, fields: list<array{name: string, role: string}>}>, values: array<string, mixed>} $theme */
        $theme = $this->state('home')['theme'];

        self::assertSame(['default', 'soft', 'dark', 'brand'], array_column($theme['schemes'], 'code'));
        self::assertSame('Dark', $theme['schemes'][2]['label']);
        self::assertSame('#18212f', $theme['schemes'][2]['colors']['background']);
        self::assertSame(['scheme_dark_background', 'scheme_dark_text', 'scheme_dark_primary'], array_column($theme['schemes'][2]['fields'], 'name'));
        self::assertSame(['background', 'text', 'primary'], array_column($theme['schemes'][0]['fields'], 'name'));
        self::assertSame('#eeeeee', $theme['values']['scheme_dark_text']);
    }

    public function testTheEditorOffersTheStyles(): void
    {
        /** @var array{presets: list<array{code: string, label: string, values: array<string, mixed>}>, groups: list<array{code: string, styled: bool}>} $theme */
        $theme = $this->state('home')['theme'];

        self::assertSame(['original', 'studio', 'botanic', 'coast', 'market'], array_column($theme['presets'], 'code'));
        self::assertSame('Studio', $theme['presets'][1]['label']);
        self::assertSame('#18181b', $theme['presets'][1]['values']['text']);
        self::assertSame([], $theme['presets'][0]['values']);
        self::assertSame(['brand' => false, 'typography' => true, 'buttons' => true, 'layout' => true], array_column($theme['groups'], 'styled', 'code'));
    }

    public function testChangingAColorWritesOneRow(): void
    {
        $this->saveTheme(['primary' => '#d6336c']);

        self::assertSame([['zone' => '@theme', 'stage' => 'draft']], $this->connection()->fetchAllAssociative('SELECT zone, stage FROM odiseo_theme_editor_layout'));
    }

    public function testGoingBackToWhatIsPublishedLeavesNoDraft(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('One moment')]);
        self::assertTrue($this->state('home')['hasDraft']);

        $this->saveSections('home', self::HOME, $this->homeSections());

        self::assertFalse($this->state('home')['hasDraft']);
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
