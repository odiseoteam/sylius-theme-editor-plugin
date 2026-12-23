<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

/** What the head of a content page tells search engines, and whoever shares its link. */
final readonly class PageMetadata
{
    /**
     * @param string|null $url the canonical one; null in a hidden page
     * @param array<string, string> $alternates the address in each language, by hreflang; none with a single language
     * @param array<string, mixed>|null $structuredData in the vocabulary of schema.org; null in a hidden page
     */
    public function __construct(
        public string $title,
        public ?string $description,
        public bool $hidden,
        public ?string $url,
        public array $alternates,
        public ?array $structuredData,
    ) {
    }
}
