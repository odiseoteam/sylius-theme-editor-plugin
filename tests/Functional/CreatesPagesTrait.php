<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Entity\Page;

/** @mixin ThemeEditorTestCase */
trait CreatesPagesTrait
{
    private function createPage(string $code, string $slug, string $title, string $content, bool $enabled = true): void
    {
        $this->createTranslatedPage($code, ['en_US' => [$slug, $title, $content]], $enabled);
    }

    /** @param array<string, array{string, string, string}> $translations slug, title and content by locale */
    private function createTranslatedPage(string $code, array $translations, bool $enabled = true): void
    {
        $page = new Page();
        $page->setCode($code);
        $page->setEnabled($enabled);
        foreach ($translations as $locale => [$slug, $title, $content]) {
            $page->setCurrentLocale($locale);
            $page->setFallbackLocale($locale);
            $translation = $page->getTranslation();
            $translation->setTitle($title);
            $translation->setSlug($slug);
            $translation->setContent($content);
        }

        $this->entityManager()->persist($page);
        $this->entityManager()->flush();
        $this->entityManager()->clear();
    }
}
