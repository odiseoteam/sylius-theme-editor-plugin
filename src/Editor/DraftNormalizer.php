<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Hook\LayoutAwareHookablesRegistry;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutRepository;
use Sylius\TwigHooks\Hookable\AbstractHookable;
use Sylius\TwigHooks\Registry\HookablesRegistry;

/**
 * Turns what the editor sends into layout rows. Only known sections and declared fields get through;
 * the list order becomes the priority.
 *
 * @phpstan-import-type Field from SectionCatalog
 * @phpstan-import-type Row from LayoutRepository
 */
final class DraftNormalizer
{
    private const ID_PATTERN = '/^[a-z0-9_]{1,64}$/';

    private const COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    private const MAX_LENGTH = ['text' => 255, 'textarea' => 2000];

    public function __construct(
        private readonly HookablesRegistry $registry,
        private readonly SectionCatalog $catalog,
    ) {
    }

    /**
     * @param array<mixed> $payload
     *
     * @return list<Row>
     */
    public function normalize(string $hook, array $payload): array
    {
        $sections = is_array($payload['sections'] ?? null) ? array_values($payload['sections']) : [];
        $hookables = $this->registry instanceof LayoutAwareHookablesRegistry ? $this->registry->getCodeEnabledFor($hook) : $this->registry->getEnabledFor($hook);
        $coreNames = array_map(static fn (AbstractHookable $hookable): string => $hookable->name, $hookables);

        $rows = [];
        $seen = [];
        foreach ($sections as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $id = is_string($item['id'] ?? null) ? $item['id'] : '';
            $type = is_string($item['type'] ?? null) ? $item['type'] : null;
            if (1 !== preg_match(self::ID_PATTERN, $id) || isset($seen[$id]) || !$this->isKnown($id, $type, $coreNames)) {
                continue;
            }
            $seen[$id] = true;

            [$settings, $props] = $this->split(
                $this->catalog->getFields($hook, $id, $type),
                is_array($item['values'] ?? null) ? $item['values'] : [],
            );

            $rows[] = [
                'name' => $id,
                'type' => $type,
                'priority' => (count($sections) - $index) * 10,
                'disabled' => false === ($item['visible'] ?? true),
                'settings' => $settings,
                'props' => $props,
            ];
        }

        return $rows;
    }

    /** @param array<string> $coreNames */
    private function isKnown(string $id, ?string $type, array $coreNames): bool
    {
        if (null === $type) {
            return in_array($id, $coreNames, true);
        }

        return $this->catalog->hasSectionType($type) && !in_array($id, $coreNames, true);
    }

    /**
     * @param array<string, Field> $fields
     * @param array<mixed> $values
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function split(array $fields, array $values): array
    {
        $settings = $props = [];
        foreach ($fields as $name => $field) {
            $value = $this->clean($field, $values[$name] ?? null);
            if (null === $value) {
                continue;
            }

            if (SectionCatalog::TARGET_PROPS === ($field['target'] ?? SectionCatalog::TARGET_SETTINGS)) {
                $props[$name] = $value;
            } else {
                $settings[$name] = $value;
            }
        }

        return [$settings, $props];
    }

    /** @param Field $field */
    private function clean(array $field, mixed $value): string|int|null
    {
        if ('number' === $field['type']) {
            if (!is_numeric($value)) {
                return null;
            }

            return max($field['min'] ?? \PHP_INT_MIN, min($field['max'] ?? \PHP_INT_MAX, (int) $value));
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ('color' === $field['type']) {
            return 1 === preg_match(self::COLOR_PATTERN, $value) ? $value : null;
        }

        $value = mb_substr($value, 0, self::MAX_LENGTH[$field['type']] ?? 255);

        return '' === $value ? null : $value;
    }
}
