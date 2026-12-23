<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Layout\Block;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOrder;
use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOverride;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;

/**
 * What is stored but the editor cannot show, because the plugin or the configuration that defined it
 * is not there, or the channel does not have that language anymore. Saving a zone keeps it in its
 * place, so it is back as soon as they are.
 */
final class UnavailableContent
{
    /**
     * @param list<string> $code the sections of the hook configured in code
     * @param list<string> $locales the languages of the channel
     */
    public function keepIn(ZoneLayout $layout, ZoneLayout $stored, SectionCatalog $catalog, string $hook, array $code, array $locales = []): ZoneLayout
    {
        $isUnavailable = static function (string $name) use ($stored, $catalog, $code): bool {
            $type = ($stored->sections[$name] ?? null)?->type;

            return null === $type ? !in_array($name, $code, true) : null === $catalog->getSectionType($type);
        };

        $sections = [];
        foreach ($layout->sections as $name => $section) {
            $before = $stored->sections[$name] ?? null;
            $sections[$name] = $before?->type === $section->type && null !== $before ? $this->section($section, $before, $catalog, $hook, $locales) : $section;
        }
        foreach ($stored->sections as $name => $section) {
            if (!isset($sections[$name]) && $isUnavailable((string) $name)) {
                $sections[$name] = $section;
            }
        }

        $shown = array_map('strval', array_keys($layout->sections));
        $unavailable = array_filter(array_diff($stored->order, $shown), $isUnavailable);

        return new ZoneLayout([] === $unavailable ? $layout->order : $this->order($stored->order, $shown, $unavailable), $sections);
    }

    /** @param list<string> $locales */
    private function section(SectionOverride $section, SectionOverride $before, SectionCatalog $catalog, string $hook, array $locales): SectionOverride
    {
        $fields = $catalog->getFields($hook, $section->name, $section->type);

        return new SectionOverride(
            $section->name,
            $section->type,
            $section->disabled,
            array_diff_key($before->settings, $fields) + $section->settings,
            array_diff_key($before->props, $fields) + $section->props,
            $section->label,
            null === $section->type ? [] : $this->blocks($section->blocks, $before->blocks, $this->byId($before->blocks), $catalog->getSectionBlocks($section->type), $catalog, $locales),
            $this->translations($section->translations, $before->translations, $fields, $locales),
        );
    }

    /**
     * @param list<Block> $blocks
     * @param list<Block> $before what their container held
     * @param array<string, Block> $stored every block the section held: they move between containers
     * @param list<string> $allowed block types the container accepts
     * @param list<string> $locales
     *
     * @return list<Block>
     */
    private function blocks(array $blocks, array $before, array $stored, array $allowed, SectionCatalog $catalog, array $locales): array
    {
        $result = [];
        foreach ($blocks as $block) {
            $previous = $stored[$block->id] ?? null;
            $known = $previous?->type === $block->type;
            $fields = $catalog->getBlockType($block->type)['fields'] ?? [];
            $result[$block->id] = new Block(
                $block->id,
                $block->type,
                $block->disabled,
                ($known ? array_diff_key($previous->settings, $fields) : []) + $block->settings,
                $block->label,
                $block->bindings,
                $this->blocks($block->children, $known ? $previous->children : [], $stored, $catalog->getBlockChildren($block->type), $catalog, $locales),
                $this->translations($block->translations, $known ? $previous->translations : [], $fields, $locales),
            );
        }

        $shown = array_map('strval', array_keys($result));
        $unavailable = [];
        foreach ($before as $block) {
            if (!isset($result[$block->id]) && (!in_array($block->type, $allowed, true) || null === $catalog->getBlockType($block->type))) {
                $result[$block->id] = $block;
                $unavailable[] = $block->id;
            }
        }
        $order = $this->order(array_map(static fn (Block $block): string => $block->id, $before), $shown, $unavailable);

        return array_map(static fn (string $id): Block => $result[$id], $order);
    }

    /**
     * @param array<string, array<string, mixed>> $translations
     * @param array<string, array<string, mixed>> $before
     * @param array<string, mixed> $fields the ones there are
     * @param list<string> $locales
     *
     * @return array<string, array<string, mixed>>
     */
    private function translations(array $translations, array $before, array $fields, array $locales): array
    {
        foreach ($before as $locale => $values) {
            $sent = $translations[$locale] ?? [];
            // Of a language the channel has, what was not sent was emptied.
            $kept = array_diff_key($values, in_array($locale, $locales, true) ? $fields : $sent);
            if ([] !== $kept) {
                $translations[$locale] = $kept + $sent;
            }
        }

        return $translations;
    }

    /**
     * Each unavailable one goes after what preceded it.
     *
     * @param list<string> $before
     * @param list<string> $shown the new order
     * @param array<string> $unavailable
     *
     * @return list<string>
     */
    private function order(array $before, array $shown, array $unavailable): array
    {
        return SectionOrder::merge(array_values(array_intersect($before, [...$shown, ...$unavailable])), $shown, $shown);
    }

    /**
     * @param list<Block> $blocks
     *
     * @return array<string, Block>
     */
    private function byId(array $blocks): array
    {
        $result = [];
        foreach ($blocks as $block) {
            $result = [$block->id => $block] + $this->byId($block->children) + $result;
        }

        return $result;
    }
}
