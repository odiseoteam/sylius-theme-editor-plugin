<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

final class ContentPageTest extends ThemeEditorTestCase
{
    use CreatesPagesTrait;

    public function testAnEnabledPageIsShownWithItsBodyCleaned(): void
    {
        $this->createPage('about_us', 'about-us', 'About us', '<p>We make <b>clothes</b>.</p><script>alert("xss")</script>');

        $this->shop('/en_US/pages/about-us');

        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextContains('h1', 'About us');
        self::assertSelectorTextContains('.te-rich strong', 'clothes');
        self::assertStringNotContainsString('alert("xss")', (string) $this->client->getResponse()->getContent());
    }

    public function testADisabledPageIsNotFound(): void
    {
        $this->createPage('draft_page', 'draft-page', 'Draft page', 'Not yet', enabled: false);

        $this->shop('/en_US/pages/draft-page');

        self::assertResponseStatusCodeSame(404);
    }
}
