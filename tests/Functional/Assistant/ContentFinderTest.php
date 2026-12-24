<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Assistant\ContentFinder;
use Odiseo\SyliusThemeEditorPlugin\Assistant\RequestException;
use Odiseo\SyliusThemeEditorPlugin\Content\MediaLibrary;
use Tests\Odiseo\SyliusThemeEditorPlugin\Functional\CreatesPagesTrait;
use Tests\Odiseo\SyliusThemeEditorPlugin\Functional\ThemeEditorTestCase;

final class ContentFinderTest extends ThemeEditorTestCase
{
    use CreatesPagesTrait;

    public function testPagesAreFoundByTheirTitle(): void
    {
        $this->createPage('about', 'about-us', 'About our shop', '<p>Hi</p>');

        self::assertSame([['value' => 'page:about', 'label' => 'About our shop']], $this->finder()->search(null, 'page', 'our shop', null));
        self::assertSame([], $this->finder()->search(null, 'page', 'nothing like this', null));
    }

    public function testImagesAreFoundByTheirName(): void
    {
        /** @var MediaLibrary $library */
        $library = static::getContainer()->get('odiseo_theme_editor.content.media_library');
        $image = $library->import(__DIR__ . '/../../../config/app/fixtures/images/logo.svg');

        self::assertContains(['value' => $image['url'], 'label' => $image['name']], $this->finder()->search(null, 'image', 'LOGO', null));
        self::assertSame([], $this->finder()->search(null, 'image', 'nothing like this', null));
    }

    public function testAnUnknownTypeSaysWhichOnesThereAre(): void
    {
        $this->expectException(RequestException::class);
        $this->expectExceptionMessage('Use one of: product, taxon, page, image.');

        $this->finder()->search(null, 'video', '', null);
    }

    private function finder(): ContentFinder
    {
        /** @var ContentFinder $finder */
        $finder = static::getContainer()->get('odiseo_theme_editor.assistant.content_finder');

        return $finder;
    }
}
