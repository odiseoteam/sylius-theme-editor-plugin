<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** A design that was published. */
final readonly class LayoutVersion
{
    /**
     * @param int $id unique within its scope; a later one is higher
     * @param \DateTimeImmutable|null $publishedAt null for what the shop showed before the first version
     * @param list<string> $zones the ones that changed
     */
    public function __construct(
        public int $id,
        public ?\DateTimeImmutable $publishedAt,
        public ?string $author,
        public array $zones,
    ) {
    }
}
