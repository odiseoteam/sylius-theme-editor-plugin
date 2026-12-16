<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

final class EditorAccessTest extends ThemeEditorTestCase
{
    public function testAnAnonymousVisitorIsSentToTheLogin(): void
    {
        $this->client->request('GET', '/admin/theme-editor/home');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/admin/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testADraftWithoutCsrfTokenIsRejected(): void
    {
        $this->signInAsAdmin();

        $this->saveSections('home', self::HOME, [$this->hero('Forged')], csrf: 'forged');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAForgedPreviewTokenShowsThePublishedShop(): void
    {
        $this->signInAsAdmin();
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Draft only')]);

        $this->shop('/en_US/?_te_preview=9999999999.abc');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('body', 'Draft only');
        self::assertStringNotContainsString('te-node:', (string) $this->client->getResponse()->getContent());
    }
}
