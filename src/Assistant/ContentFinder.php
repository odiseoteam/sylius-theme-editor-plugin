<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Content\LinkCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\MediaLibrary;

/** Finds what links and images can point to. */
final class ContentFinder
{
    public const IMAGE = 'image';

    private const LIMIT = 20;

    public function __construct(
        private readonly EditedThemeProvider $themes,
        private readonly LinkCatalog $links,
        private readonly MediaLibrary $library,
    ) {
    }

    /**
     * @param string $query part of the name
     *
     * @return list<array{value: string, label: string}> what to write in the field, and its name
     *
     * @throws RequestException
     */
    public function search(?string $channel, string $type, string $query, ?string $locale): array
    {
        $locale = (string) $this->themes->get($channel)->locale($locale);
        if (self::IMAGE !== $type) {
            return in_array($type, LinkCatalog::TYPES, true)
                ? $this->links->search($type, $query, $locale)
                : throw RequestException::unknown('type', $type, [...LinkCatalog::TYPES, self::IMAGE]);
        }

        $images = array_filter($this->library->all(), static fn (array $image): bool => '' === $query || false !== mb_stripos($image['name'], $query));

        return array_map(static fn (array $image): array => ['value' => $image['url'], 'label' => $image['name']], array_slice(array_values($images), 0, self::LIMIT));
    }
}
