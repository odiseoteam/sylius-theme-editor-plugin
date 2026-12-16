<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

final class PreviewTest extends ThemeEditorTestCase
{
    public function testEverySaveRenewsThePreviewAddress(): void
    {
        $this->signInAsAdmin();

        $this->saveSections('product', 'sylius_shop.product.show.content', [$this->hero('Renewed')]);

        /** @var array{preview: array{previewUrl: string, sectionPreviewUrl: string}} $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        $this->shop($answer['preview']['previewUrl']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Renewed');
        $this->shop(str_replace('__type__', 'hero', $answer['preview']['sectionPreviewUrl']));
        self::assertResponseIsSuccessful();
    }
}
