<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Layout\AssistantRun;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Twig\Environment;

final class BrandTest extends ThemeEditorTestCase
{
    private const LOGO = '/media/theme-editor/logo-1a2b3c4d.svg';

    /** Something only Sylius's own logo has. */
    private const SYLIUS_LOGO = 'viewBox="0 0 3512 1033"';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsAdmin();
    }

    public function testTheShopKeepsItsLogoUntilOneIsChosen(): void
    {
        $crawler = $this->shop();

        self::assertSame(2, substr_count((string) $this->client->getResponse()->getContent(), self::SYLIUS_LOGO));
        self::assertCount(0, $crawler->filter('.te-logo'));
    }

    public function testTheChosenLogoShowsInHeaderAndFooter(): void
    {
        $this->saveTheme(['logo' => self::LOGO, 'logo_width' => 200]);
        $this->publish();

        $logos = $this->shop()->filter('img.te-logo');

        self::assertCount(2, $logos);
        self::assertSame(self::LOGO, $logos->attr('src'));
        self::assertSame('width: 200px', $logos->attr('style'));
        self::assertSame('Fashion Web Store', $logos->attr('alt'));
        self::assertStringNotContainsString(self::SYLIUS_LOGO, (string) $this->client->getResponse()->getContent());
    }

    public function testWithoutAWidthItTakesTheDefaultOne(): void
    {
        $this->saveTheme(['logo' => self::LOGO]);
        $this->publish();

        self::assertSame('width: 160px', $this->shop()->filter('img.te-logo')->attr('style'));
    }

    public function testALogoAddressCannotBreakTheMarkup(): void
    {
        $this->saveTheme(['logo' => '/x" onerror="alert(1)']);
        $this->publish();

        $this->shop();

        self::assertStringNotContainsString('onerror="alert(1)"', (string) $this->client->getResponse()->getContent());
    }

    public function testAPageWithoutAStoredLayoutShowsTheOriginalLogo(): void
    {
        static::getContainer()->set('odiseo_theme_editor.layout.storage', new class() implements LayoutStorageInterface {
            public function live(LayoutScope $scope): array
            {
                throw new \RuntimeException('The database is down.');
            }

            public function working(LayoutScope $scope): array
            {
                throw new \RuntimeException('The database is down.');
            }

            public function hasDraft(LayoutScope $scope): bool
            {
                throw new \RuntimeException('The database is down.');
            }

            public function saveDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
            {
            }

            public function publish(LayoutScope $scope, array $revisions, ?string $author = null): void
            {
            }

            public function discard(LayoutScope $scope): void
            {
            }

            public function restore(LayoutScope $scope, array $documents, bool $replaceDraft): void
            {
            }

            public function saveAssistantDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
            {
            }

            public function assistantRun(LayoutScope $scope): ?AssistantRun
            {
                return null;
            }

            public function undoAssistantRun(LayoutScope $scope, string $revision): void
            {
            }
        });
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        self::assertStringContainsString(self::SYLIUS_LOGO, $twig->render('@SyliusShop/shared/error/layout/logo.html.twig'));
    }

    public function testTheFavicon(): void
    {
        $this->shop();
        self::assertStringNotContainsString('rel="icon"', (string) $this->client->getResponse()->getContent());

        $this->saveTheme(['favicon' => '/media/theme-editor/icon-1a2b3c4d.png']);
        $this->publish();

        foreach (['/en_US/', '/en_US/login'] as $path) {
            self::assertSame('/media/theme-editor/icon-1a2b3c4d.png', $this->shop($path)->filter('head link[rel="icon"]')->attr('href'), $path);
        }
    }
}
