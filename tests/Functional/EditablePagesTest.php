<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class EditablePagesTest extends ThemeEditorTestCase
{
    use CreatesPagesTrait;

    #[DataProvider('providePages')]
    public function testThePageOpensAndItsPreviewIsMarked(string $page): void
    {
        $this->signInAsAdmin();
        $this->createPage('about_us', 'about-us', 'About us', 'We make clothes.');

        $this->editorConfig($page);
        $this->preview($page);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('te-node:', (string) $this->client->getResponse()->getContent());
    }

    /** @return iterable<string, array{string}> */
    public static function providePages(): iterable
    {
        foreach (['home', 'product', 'taxon', 'cart', 'content_page', 'login', 'register', 'contact'] as $page) {
            yield $page => [$page];
        }
    }
}
