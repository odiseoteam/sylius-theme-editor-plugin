<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Sylius\Component\Resource\Repository\RepositoryInterface;

interface PageRepositoryInterface extends RepositoryInterface
{
    public function findOneByCode(string $code): ?PageInterface;

    public function findOneEnabledBySlug(string $slug, string $locale): ?PageInterface;

    public function findLatestEnabled(): ?PageInterface;

    /** @return list<PageInterface> */
    public function findByTitlePart(string $phrase, string $locale, int $limit): array;
}
