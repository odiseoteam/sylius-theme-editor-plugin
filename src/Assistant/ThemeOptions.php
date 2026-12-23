<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The sections and blocks a page can have. The fields of each one only when asked for: all of them
 * would not leave an assistant much room for anything else.
 *
 * @phpstan-import-type Field from SectionCatalog
 *
 * @phpstan-type FieldOption array{name: string, label: string, type: string, min?: int, max?: int, step?: int, unit?: string, options?: array<string, string>, default?: mixed, translatable?: true}
 * @phpstan-type SectionOption array{type: string, label: string, goesIn: list<'page'|'section'>, blocks: list<string>, fields?: list<FieldOption>}
 * @phpstan-type BlockOption array{type: string, label: string, blocks: list<string>, fields?: list<FieldOption>}
 */
final class ThemeOptions
{
    public function __construct(
        private readonly EditedThemeProvider $themes,
        private readonly Presets $presets,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<string> $types the ones to describe with their fields; every one, without them, when empty
     *
     * @return array{sections: list<SectionOption>, blocks: list<BlockOption>}
     *
     * @throws RequestException
     */
    public function list(?string $channel, array $types = []): array
    {
        $catalog = $this->themes->get($channel)->catalog;
        $sectionTypes = $catalog->getSectionTypes();
        $blockTypes = $catalog->getBlockTypes();
        foreach ($types as $type) {
            if (!isset($sectionTypes[$type]) && !isset($blockTypes[$type])) {
                throw RequestException::unknown('section or block type', $type, array_unique([...array_keys($sectionTypes), ...array_keys($blockTypes)]));
            }
        }
        $isAsked = static fn (string $type): bool => [] === $types || in_array($type, $types, true);

        $sections = $blocks = [];
        foreach (array_filter($sectionTypes, $isAsked, \ARRAY_FILTER_USE_KEY) as $code => $type) {
            $sections[] = [
                'type' => $code,
                'label' => $this->translator->trans($type['label']),
                // At the top of the page, or inside the sections that accept others.
                'goesIn' => [...($type['root'] ? ['page'] : []), ...($type['nested'] ? ['section'] : [])],
                'blocks' => $catalog->getSectionBlocks($code),
            ] + ([] === $types ? [] : ['fields' => $this->fields($type['fields'])]);
        }
        foreach (array_filter($blockTypes, $isAsked, \ARRAY_FILTER_USE_KEY) as $code => $type) {
            $blocks[] = [
                'type' => $code,
                'label' => $this->translator->trans($type['label']),
                'blocks' => $catalog->getBlockChildren($code),
            ] + ([] === $types ? [] : ['fields' => $this->fields($type['fields'])]);
        }

        return ['sections' => $sections, 'blocks' => $blocks];
    }

    /**
     * @param array<string, Field> $fields
     *
     * @return list<FieldOption>
     */
    public function fields(array $fields): array
    {
        $defaults = $this->presets->defaults($fields);
        $described = [];
        foreach ($fields as $name => $field) {
            if ('header' === $field['type']) {
                continue;
            }
            /** @var FieldOption $option */
            $option = array_filter([
                'name' => $name,
                'label' => $this->translator->trans($field['label']),
                'type' => $field['type'],
                'min' => $field['min'] ?? null,
                'max' => $field['max'] ?? null,
                'step' => $field['step'] ?? null,
                'unit' => $field['unit'] ?? null,
                'options' => isset($field['options']) ? array_map(fn (string $label): string => $this->translator->trans($label), $field['options']) : null,
                'default' => $defaults[$name] ?? null,
                'translatable' => SectionCatalog::isTranslatable($field) ? true : null,
            ], static fn (mixed $value): bool => null !== $value);
            $described[] = $option;
        }

        return $described;
    }
}
