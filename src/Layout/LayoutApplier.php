<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Preview\Marker;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;

/**
 * Applies a stored layout to the hookables configured in code: hides, tweaks, adds and sorts them.
 *
 * @phpstan-import-type Field from SectionCatalog
 */
final class LayoutApplier
{
    /** The scheme a section rendered by a template that is not ours is wrapped with. */
    public const WRAP_KEY = 'te_scheme';

    /**
     * @param array<AbstractHookable> $hookables enabled hookables, in the order the code gives them
     * @param array<string> $hooksNames
     * @param callable(string): (ZoneLayout|null) $zones the stored layout of a hook
     *
     * @return list<AbstractHookable>
     */
    public function apply(array $hookables, array $hooksNames, callable $zones, SectionCatalog $catalog, bool $preview = false): array
    {
        $layouts = array_filter(array_combine($hooksNames, array_map($zones, $hooksNames)));
        if ([] === $layouts) {
            return array_values($hookables);
        }

        $code = $sections = $added = [];
        foreach ($hookables as $hookable) {
            $code[] = $hookable->name;
            $override = ($layouts[$hookable->hookName] ?? null)?->sections[$hookable->name] ?? null;
            if (true !== $override?->disabled) {
                $sections[$hookable->name] = null === $override ? $hookable : $this->override($hookable, $override, $catalog->getFields($hookable->hookName, $hookable->name, null));
            }
        }

        foreach ($layouts as $hookName => $layout) {
            foreach ($layout->added() as $name) {
                if (in_array($name, $code, true) || $layout->sections[$name]->disabled) {
                    continue;
                }

                $section = $this->create($hookName, $layout->sections[$name], $catalog, $preview);
                if (null !== $section) {
                    $sections[$name] = $section;
                    $added[] = $name;
                }
            }
        }

        // Hooks that share a template are merged: the first one with an order of its own decides.
        $orders = array_filter(array_map(static fn (ZoneLayout $layout): array => $layout->order, $layouts));
        $order = SectionOrder::merge($code, array_values($orders)[0] ?? [], $added);

        return array_values(array_filter(array_map(static fn (string $name): ?AbstractHookable => $sections[$name] ?? null, $order)));
    }

    /** Builds the hookable of a section the merchant added; null when its type is not registered. */
    public function create(string $hookName, SectionOverride $override, SectionCatalog $catalog, bool $preview = false): ?AbstractHookable
    {
        $type = $catalog->getSectionType((string) $override->type);
        if (null === $type) {
            return null;
        }

        $allowed = $catalog->getSectionBlocks((string) $override->type);
        $configuration = array_replace($override->settings, [
            'blocks' => $this->blocks(Marker::nodeKey($hookName, $override->name), $override->blocks, $allowed, $catalog, $preview),
        ]);

        if (null !== $type['component']) {
            return new HookableComponent($hookName, $override->name, $type['component'], array_replace($type['props'], $override->props), [], $this->withScheme($configuration, $type['fields']));
        }

        return null === $type['template'] ? null : new HookableTemplate($hookName, $override->name, $type['template'], [], $configuration);
    }

    /**
     * @param list<Block> $blocks
     * @param list<string> $allowed block types the parent accepts
     *
     * @return list<array<string, mixed>> what the block templates receive
     */
    private function blocks(string $sectionKey, array $blocks, array $allowed, SectionCatalog $catalog, bool $preview): array
    {
        $result = [];
        foreach ($blocks as $block) {
            $type = in_array($block->type, $allowed, true) ? $catalog->getBlockType($block->type) : null;
            if (null === $type || $block->disabled) {
                continue;
            }

            $key = $sectionKey . '|' . $block->id;
            $result[] = [
                'id' => $block->id,
                'type' => $block->type,
                'template' => $type['template'],
                'settings' => $block->settings,
                'bindings' => $block->bindings,
                'blocks' => $this->blocks($sectionKey, $block->children, $catalog->getBlockChildren($block->type), $catalog, $preview),
                'open' => $preview ? Marker::open($key) : '',
                'close' => $preview ? Marker::close($key) : '',
            ];
        }

        return $result;
    }

    /**
     * Marks the configuration with the scheme picked in its color scheme field, if it still exists.
     *
     * @param array<string, mixed> $configuration
     * @param array<string, Field> $fields
     *
     * @return array<string, mixed>
     */
    private function withScheme(array $configuration, array $fields): array
    {
        foreach ($fields as $name => $field) {
            $value = $configuration[$name] ?? null;
            if ('color_scheme' === $field['type'] && is_string($value) && isset($field['options'][$value])) {
                $configuration[self::WRAP_KEY] = $value;
            }
        }

        return $configuration;
    }

    /**
     * The same hookable with other settings. Its own array has the constructor arguments of the
     * installed Twig Hooks version: 0.9 has no conditions.
     */
    /** @param array<string, Field> $fields */
    private function override(AbstractHookable $hookable, SectionOverride $override, array $fields): AbstractHookable
    {
        $configuration = $this->withScheme(array_replace($hookable->configuration, $override->settings), $fields);

        if ($hookable instanceof HookableTemplate) {
            /** @var array{hookName: string, name: string, template: string, context: array<string, mixed>, configuration: array<string, mixed>, priority: int} $arguments */
            $arguments = array_replace($hookable->toArray(), ['configuration' => $configuration]);

            return new HookableTemplate(...$arguments);
        }
        if ($hookable instanceof HookableComponent) {
            /** @var array{hookName: string, name: string, component: string, props: array<string, mixed>, context: array<string, mixed>, configuration: array<string, mixed>, priority: int} $arguments */
            $arguments = array_replace($hookable->toArray(), [
                'configuration' => $configuration,
                'props' => array_replace($hookable->props, $override->props),
            ]);

            return new HookableComponent(...$arguments);
        }

        return $hookable;
    }
}
