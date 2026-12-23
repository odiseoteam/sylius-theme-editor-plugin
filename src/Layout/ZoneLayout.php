<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/**
 * The stored layout of a hook: only what differs from the code. Next to "settings", in sections and
 * blocks, "translations" holds what changes per locale; a locale without a value uses the one in
 * "settings".
 */
final class ZoneLayout
{
    /**
     * @param list<string> $order empty when it is the one in code
     * @param array<string, SectionOverride> $sections
     */
    public function __construct(
        public readonly array $order = [],
        public readonly array $sections = [],
    ) {
    }

    /** @param array<string, mixed> $document */
    public static function fromDocument(array $document): self
    {
        $sections = [];
        foreach (is_array($document['sections'] ?? null) ? $document['sections'] : [] as $name => $data) {
            if (is_array($data)) {
                $sections[(string) $name] = SectionOverride::fromArray((string) $name, $data);
            }
        }

        return new self(
            array_values(array_filter(is_array($document['order'] ?? null) ? $document['order'] : [], 'is_string')),
            $sections,
        );
    }

    /** @return array<string, mixed> empty when nothing differs from the code */
    public function toDocument(): array
    {
        return array_filter([
            'order' => $this->order,
            'sections' => array_filter(array_map(static fn (SectionOverride $section): array => $section->toArray(), $this->sections)),
        ]);
    }

    /** @return list<string> the sections the merchant added */
    public function added(): array
    {
        return array_values(array_map(
            static fn (SectionOverride $section): string => $section->name,
            array_filter($this->sections, static fn (SectionOverride $section): bool => null !== $section->type),
        ));
    }
}
