<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Entity\Page;

/** @mixin ThemeEditorTestCase */
trait CreatesPagesTrait
{
    private function createPage(string $code, string $slug, string $title, string $content, bool $enabled = true): void
    {
        $page = new Page();
        $page->setCode($code);
        $page->setEnabled($enabled);
        $page->setCurrentLocale('en_US');
        $page->setFallbackLocale('en_US');
        $translation = $page->getTranslation();
        $translation->setTitle($title);
        $translation->setSlug($slug);
        $translation->setContent($content);

        $this->entityManager()->persist($page);
        $this->entityManager()->flush();
        $this->entityManager()->clear();
    }
}
