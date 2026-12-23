<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Fixture;

use Odiseo\SyliusThemeEditorPlugin\Entity\PageInterface;
use Odiseo\SyliusThemeEditorPlugin\Fixture\PageFixture;
use Odiseo\SyliusThemeEditorPlugin\Repository\PageRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PageFixtureTest extends KernelTestCase
{
    private const OPTIONS = ['code' => 'returns', 'title' => 'Returns', 'slug' => 'returns', 'content' => '<p>Thirty days.</p>', 'enabled' => true, 'meta_title' => null, 'meta_description' => null, 'hidden_from_search' => false];

    public function testItWritesThePageInEveryLocale(): void
    {
        $this->fixture()->load(self::OPTIONS);

        foreach (['en_US', 'es_ES'] as $locale) {
            $page = $this->pages()->findOneEnabledBySlug('returns', $locale);
            self::assertSame('Returns', $page?->getTranslation($locale)->getTitle());
            self::assertSame('<p>Thirty days.</p>', $page->getTranslation($locale)->getContent());
        }
    }

    public function testLoadingItTwiceKeepsOnePage(): void
    {
        $this->fixture()->load(self::OPTIONS);
        $this->fixture()->load(['title' => 'Returns and refunds'] + self::OPTIONS);

        self::assertCount(1, $this->pages()->findBy(['code' => 'returns']));
        self::assertSame('Returns and refunds', $this->pages()->findOneByCode('returns')?->getTranslation('en_US')->getTitle());
    }

    public function testItWritesWhatSearchEnginesShow(): void
    {
        $this->fixture()->load(self::OPTIONS);
        $page = $this->pages()->findOneByCode('returns');
        self::assertInstanceOf(PageInterface::class, $page);
        self::assertNull($page->getTranslation('en_US')->getMetaTitle());
        self::assertNull($page->getTranslation('en_US')->getMetaDescription());
        self::assertFalse($page->isHiddenFromSearch());

        $this->fixture()->load(['meta_title' => 'Easy returns', 'meta_description' => 'Thirty days.', 'hidden_from_search' => true] + self::OPTIONS);
        $page = $this->pages()->findOneByCode('returns');
        self::assertInstanceOf(PageInterface::class, $page);
        self::assertSame('Easy returns', $page->getTranslation('en_US')->getMetaTitle());
        self::assertSame('Thirty days.', $page->getTranslation('en_US')->getMetaDescription());
        self::assertTrue($page->isHiddenFromSearch());
    }

    private function fixture(): PageFixture
    {
        /** @var PageFixture $fixture */
        $fixture = self::getContainer()->get('odiseo_theme_editor.fixture.page');

        return $fixture;
    }

    private function pages(): PageRepositoryInterface
    {
        /** @var PageRepositoryInterface $pages */
        $pages = self::getContainer()->get('odiseo_theme_editor.repository.page');

        return $pages;
    }
}
