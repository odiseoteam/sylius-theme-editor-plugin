<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Preview\Marker;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;

final class LayoutApplier
{
    public function __construct(private readonly SectionCatalog $catalog)
    {
    }

    /**
     * @param array<AbstractHookable> $hookables enabled hookables, as configured in code
     * @param array<string> $hooksNames
     * @param array<string, array<string, SectionOverride>> $overrides
     *
     * @return list<AbstractHookable>
     */
    public function apply(array $hookables, array $hooksNames, array $overrides, bool $preview = false): array
    {
        $result = [];
        foreach ($hookables as $hookable) {
            $override = $overrides[$hookable->hookName][$hookable->name] ?? null;
            if (null === $override) {
                $result[$hookable->name] = $hookable;

                continue;
            }

            if (!$override->disabled) {
                $result[$hookable->name] = $this->override($hookable, $override);
            }
        }

        foreach ($hooksNames as $hookName) {
            foreach ($overrides[$hookName] ?? [] as $name => $override) {
                if (null === $override->type || $override->disabled || isset($result[$name])) {
                    continue;
                }

                $section = $this->create($hookName, $override, $preview);
                if (null !== $section) {
                    $result[$name] = $section;
                }
            }
        }

        $result = array_values($result);
        // Stable sort: equal priorities keep the order Twig Hooks gave them.
        usort($result, static fn (AbstractHookable $a, AbstractHookable $b): int => $b->priority() <=> $a->priority());

        return $result;
    }

    /** Builds the hookable of a section the merchant added; null when its type is not registered. */
    public function create(string $hookName, SectionOverride $override, bool $preview = false): ?AbstractHookable
    {
        $type = $this->catalog->getSectionType((string) $override->type);
        if (null === $type) {
            return null;
        }

        $configuration = array_replace($override->settings, ['blocks' => $this->blocks($hookName, $override, $type['blocks'], $preview)]);

        if (null !== $type['component']) {
            return new HookableComponent($hookName, $override->name, $type['component'], array_replace($type['props'], $override->props), [], $configuration, $override->priority);
        }

        if (null === $type['template']) {
            return null;
        }

        return new HookableTemplate($hookName, $override->name, $type['template'], [], $configuration, $override->priority);
    }

    /**
     * @param list<string> $allowed block types the section accepts
     *
     * @return list<array{id: string, type: string, template: string, settings: array<string, mixed>, open: string, close: string}>
     */
    private function blocks(string $hookName, SectionOverride $override, array $allowed, bool $preview): array
    {
        $blocks = [];
        foreach ($override->blocks as $block) {
            $type = in_array($block['type'], $allowed, true) ? $this->catalog->getBlockType($block['type']) : null;
            if (null === $type || $block['disabled']) {
                continue;
            }

            $key = Marker::nodeKey($hookName, $override->name, $block['id']);
            $blocks[] = [
                'id' => $block['id'],
                'type' => $block['type'],
                'template' => $type['template'],
                'settings' => $block['settings'],
                'open' => $preview ? Marker::open($key) : '',
                'close' => $preview ? Marker::close($key) : '',
            ];
        }

        return $blocks;
    }

    private function override(AbstractHookable $hookable, SectionOverride $override): AbstractHookable
    {
        $configuration = array_replace($hookable->configuration, $override->settings);
        $priority = $override->priority ?? $hookable->priority();

        return match (true) {
            $hookable instanceof HookableTemplate => new HookableTemplate(
                $hookable->hookName,
                $hookable->name,
                $hookable->template,
                $hookable->context,
                $configuration,
                $priority,
                $hookable->condition,
            ),
            $hookable instanceof HookableComponent => new HookableComponent(
                $hookable->hookName,
                $hookable->name,
                $hookable->component,
                array_replace($hookable->props, $override->props),
                $hookable->context,
                $configuration,
                $priority,
                $hookable->condition,
            ),
            default => $hookable,
        };
    }
}
