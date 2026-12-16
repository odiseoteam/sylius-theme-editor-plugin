<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

final class ConcurrentEditingTest extends ThemeEditorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsAdmin();
    }

    public function testTheSecondSaveOfTheSameZoneIsAConflict(): void
    {
        $loadedByBoth = $this->revision('home', '@theme');

        $this->saveTheme(['primary' => '#ff0000'], $loadedByBoth);
        self::assertResponseIsSuccessful();
        $this->saveTheme(['radius' => 12], $loadedByBoth);

        self::assertResponseStatusCodeSame(409);
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['revisions' => ['@theme' => $this->revision('home', '@theme')]], $answer);

        /** @var array{values: array<string, mixed>} $theme */
        $theme = $this->state('home')['theme'];
        self::assertSame(['primary' => '#ff0000'], $theme['values']);
    }

    public function testDifferentZonesAreBothSaved(): void
    {
        $theme = $this->revision('home', '@theme');
        $home = $this->revision('home', self::HOME);

        $this->saveTheme(['primary' => '#ff0000'], $theme);
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Both fit')], revision: $home);
        self::assertResponseIsSuccessful();

        $this->preview('home');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('--bs-primary:#ff0000', $html);
        self::assertStringContainsString('Both fit', $html);
    }
}
