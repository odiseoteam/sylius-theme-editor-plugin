<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Hookable\HookableComponent;
use Sylius\TwigHooks\Hookable\HookableTemplate;

final class LayoutApplier
{
    /** @param array<string, string> $sectionTypes section type => Twig template */
    public function __construct(private readonly array $sectionTypes)
    {
    }

    /**
     * @param array<AbstractHookable> $hookables enabled hookables, as configured in code
     * @param array<string> $hooksNames
     * @param array<string, array<string, SectionOverride>> $overrides
     *
     * @return list<AbstractHookable>
     */
    public function apply(array $hookables, array $hooksNames, array $overrides): array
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
                $template = null === $override->type ? null : ($this->sectionTypes[$override->type] ?? null);
                if (null === $template || $override->disabled || isset($result[$name])) {
                    continue;
                }

                $result[$name] = new HookableTemplate($hookName, $name, $template, [], $override->settings, $override->priority);
            }
        }

        $result = array_values($result);
        // Stable sort: equal priorities keep the order Twig Hooks gave them.
        usort($result, static fn (AbstractHookable $a, AbstractHookable $b): int => $b->priority() <=> $a->priority());

        return $result;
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
