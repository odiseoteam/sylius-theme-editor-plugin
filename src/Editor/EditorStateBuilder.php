<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Hook\LayoutAwareHookablesRegistry;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutRepository;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStage;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Registry\HookablesRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the editor shows for a hook: the sections configured in code merged with the stored layout
 * (the draft when there is one), in render order.
 *
 * @phpstan-import-type Field from SectionCatalog
 * @phpstan-import-type Row from LayoutRepository
 */
final class EditorStateBuilder
{
    public function __construct(
        private readonly HookablesRegistry $registry,
        private readonly LayoutRepository $repository,
        private readonly SectionCatalog $catalog,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array{hasDraft: bool, sections: list<array<string, mixed>>, sectionTypes: array<string, array<string, mixed>>} */
    public function build(string $hook): array
    {
        $hasDraft = $this->repository->hasDraft($hook);
        $rows = [];
        foreach ($this->repository->findByHookAndStage($hook, $hasDraft ? LayoutStage::DRAFT : LayoutStage::LIVE) as $row) {
            $rows[$row['name']] = $row;
        }

        $items = [];
        foreach ($this->codeHookables($hook) as $hookable) {
            $row = $rows[$hookable->name] ?? null;
            unset($rows[$hookable->name]);
            $fields = $this->catalog->getFields($hook, $hookable->name, null);

            $items[] = ['priority' => $row['priority'] ?? $hookable->priority(), 'section' => [
                'id' => $hookable->name,
                'kind' => 'core',
                'type' => null,
                'label' => $this->catalog->getLabel($hook, $hookable->name, null),
                'visible' => !($row['disabled'] ?? false),
                'fields' => $this->describe($fields),
                // Objects, not arrays: an empty PHP array reaches JS as [] and drops the keys set on it.
                'values' => (object) $this->values($fields, $row),
                'defaults' => (object) $this->codeDefaults($fields, $hookable),
            ]];
        }

        foreach ($rows as $row) {
            if (null === $row['type'] || !$this->catalog->hasSectionType($row['type'])) {
                continue;
            }

            $fields = $this->catalog->getFields($hook, $row['name'], $row['type']);
            $items[] = ['priority' => $row['priority'] ?? 0, 'section' => [
                'id' => $row['name'],
                'kind' => 'custom',
                'type' => $row['type'],
                'label' => $this->catalog->getLabel($hook, $row['name'], $row['type']),
                'visible' => !$row['disabled'],
                'fields' => $this->describe($fields),
                'values' => (object) $this->values($fields, $row),
                'defaults' => new \stdClass(),
            ]];
        }

        usort($items, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);

        return [
            'hasDraft' => $hasDraft,
            'sections' => array_column($items, 'section'),
            'sectionTypes' => $this->sectionTypes($hook),
        ];
    }

    /** @return array<AbstractHookable> */
    private function codeHookables(string $hook): array
    {
        return $this->registry instanceof LayoutAwareHookablesRegistry
            ? $this->registry->getCodeEnabledFor($hook)
            : $this->registry->getEnabledFor($hook);
    }

    /** @return array<string, array<string, mixed>> */
    private function sectionTypes(string $hook): array
    {
        $types = [];
        foreach ($this->catalog->getSectionTypeLabels() as $type => $label) {
            $fields = $this->catalog->getFields($hook, '', $type);
            $types[$type] = [
                'label' => $label,
                'fields' => $this->describe($fields),
                'defaults' => (object) array_filter(array_map(static fn (array $field): mixed => $field['default'] ?? null, $fields), static fn (mixed $value): bool => null !== $value),
            ];
        }

        return $types;
    }

    /**
     * @param array<string, Field> $fields
     *
     * @return list<array<string, mixed>>
     */
    private function describe(array $fields): array
    {
        $described = [];
        foreach ($fields as $name => $field) {
            $described[] = ['name' => $name] + array_intersect_key($field, array_flip(['label', 'type', 'min', 'max']));
        }

        return $described;
    }

    /**
     * @param array<string, Field> $fields
     * @param Row|null $row
     *
     * @return array<string, mixed>
     */
    private function values(array $fields, ?array $row): array
    {
        $values = [];
        foreach ($fields as $name => $field) {
            $target = $field['target'] ?? SectionCatalog::TARGET_SETTINGS;
            $source = SectionCatalog::TARGET_PROPS === $target ? ($row['props'] ?? []) : ($row['settings'] ?? []);
            if (array_key_exists($name, $source)) {
                $values[$name] = $source[$name];
            }
        }

        return $values;
    }

    /**
     * What a core section shows when the merchant leaves a field empty.
     *
     * @param array<string, Field> $fields
     *
     * @return array<string, mixed>
     */
    private function codeDefaults(array $fields, AbstractHookable $hookable): array
    {
        $defaults = [];
        foreach ($fields as $name => $field) {
            $source = SectionCatalog::TARGET_PROPS === ($field['target'] ?? SectionCatalog::TARGET_SETTINGS)
                ? ($hookable instanceof HookableComponent ? $hookable->props : [])
                : $hookable->configuration;
            $value = $source[$name] ?? null;
            $defaults[$name] = is_string($value) ? $this->translator->trans($value) : $value;
        }

        return $defaults;
    }
}
