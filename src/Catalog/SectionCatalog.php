<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Catalog;

/**
 * What the editor knows about pages and sections, from the bundle configuration.
 *
 * @phpstan-type Field array{label: string, type: string, default?: mixed, target?: string, min?: int, max?: int}
 * @phpstan-type Page array{label: string, hook: string, route: string, resource: string|null}
 */
final class SectionCatalog
{
    public const TARGET_SETTINGS = 'settings';

    public const TARGET_PROPS = 'props';

    /**
     * @param array<string, Page> $pages
     * @param array<string, array{label: string, template: string, fields: array<string, Field>}> $sectionTypes
     * @param array<string, array<string, array{label: string, fields: array<string, Field>}>> $coreSections
     */
    public function __construct(
        private readonly array $pages,
        private readonly array $sectionTypes,
        private readonly array $coreSections,
    ) {
    }

    /** @return array<string, Page> */
    public function getPages(): array
    {
        return $this->pages;
    }

    /** @return Page|null */
    public function getPage(string $code): ?array
    {
        return $this->pages[$code] ?? null;
    }

    public function isPageHook(string $hook): bool
    {
        foreach ($this->pages as $page) {
            if ($page['hook'] === $hook) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> section type => label */
    public function getSectionTypeLabels(): array
    {
        return array_map(static fn (array $type): string => $type['label'], $this->sectionTypes);
    }

    public function hasSectionType(string $type): bool
    {
        return isset($this->sectionTypes[$type]);
    }

    public function getLabel(string $hook, string $name, ?string $type): string
    {
        if (null !== $type) {
            return $this->sectionTypes[$type]['label'] ?? $type;
        }

        return $this->coreSections[$hook][$name]['label'] ?? ucfirst(str_replace('_', ' ', $name));
    }

    /**
     * Fields of added sections always go to the configuration; core ones say where each field goes.
     *
     * @return array<string, Field>
     */
    public function getFields(string $hook, string $name, ?string $type): array
    {
        if (null !== $type) {
            return array_map(
                static fn (array $field): array => ['target' => self::TARGET_SETTINGS] + $field,
                $this->sectionTypes[$type]['fields'] ?? [],
            );
        }

        return $this->coreSections[$hook][$name]['fields'] ?? [];
    }
}
