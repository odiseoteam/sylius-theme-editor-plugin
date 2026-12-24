<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\LinkCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;

/**
 * Checks a value as FieldCleaner does, but says what is wrong where that one drops or adjusts it: an
 * assistant has to know that something it wrote is not there.
 *
 * @phpstan-import-type Field from SectionCatalog
 */
final class ValueChecker
{
    /** @param \Closure(string): bool $linkExists whether there is something behind "product:CODE" */
    public function __construct(
        private readonly FieldCleaner $cleaner,
        private readonly \Closure $linkExists,
    ) {
    }

    /**
     * @param Field $field
     *
     * @return string|int|bool|null what to store; null to leave the field unset
     *
     * @throws RequestException
     */
    public function check(array $field, mixed $value): string|int|bool|null
    {
        if (null === $value) {
            return null;
        }

        return match ($field['type']) {
            'number', 'range' => $this->number($field, $value),
            'toggle' => is_bool($value) ? $value : throw new RequestException('It has to be true or false.'),
            'select', 'segmented', 'color_scheme', 'font' => $this->option($field, $value),
            default => $this->text($field, $value),
        };
    }

    /** @param Field $field */
    private function number(array $field, mixed $value): int
    {
        $number = is_int($value) || is_string($value) || is_float($value) ? filter_var($value, \FILTER_VALIDATE_INT) : false;
        if (false !== $number && $number === $this->cleaner->clean($field, $number)) {
            return $number;
        }

        throw new RequestException('It has to be a whole number' . match (true) {
            isset($field['min'], $field['max']) => sprintf(' from %d to %d.', $field['min'], $field['max']),
            isset($field['min']) => sprintf(', %d or more.', $field['min']),
            isset($field['max']) => sprintf(', %d or less.', $field['max']),
            default => '.',
        });
    }

    /** @param Field $field */
    private function option(array $field, mixed $value): string
    {
        $options = $field['options'] ?? [];
        if ((is_string($value) || is_int($value)) && isset($options[$value])) {
            return (string) $value;
        }

        throw new RequestException(sprintf('%s is not an option. Use one of: %s.', is_scalar($value) ? '"' . $value . '"' : 'That', implode(', ', array_keys($options))));
    }

    /** @param Field $field */
    private function text(array $field, mixed $value): ?string
    {
        if (!is_string($value)) {
            throw new RequestException('It has to be a text.');
        }
        $value = trim($value);
        if ('' === $value) {
            return null;
        }

        $clean = $this->cleaner->clean($field, $value);
        if (null === $clean) {
            throw new RequestException(match ($field['type']) {
                'color' => 'It has to be a color such as #1a2b3c.',
                'image' => 'It has to be the address of an image, starting with / or https://.',
                'url' => 'It has to be an address starting with /, # or https://.',
                'link' => 'It has to be home, product:CODE, taxon:CODE, page:CODE, or an address starting with /, #, https://, mailto: or tel:.',
                'richtext' => 'Nothing is left of it: only text and simple formatting are allowed.',
                default => 'It is not valid.',
            });
        }
        $clean = (string) $clean;

        if ('richtext' === $field['type']) {
            // Cleaning it adds tags, and it is cleaned again before it is stored.
            if (max(mb_strlen($value), mb_strlen($clean)) > FieldCleaner::RICH_TEXT_MAX_LENGTH) {
                throw new RequestException(sprintf('It is too long: %d characters at most, with its tags.', FieldCleaner::RICH_TEXT_MAX_LENGTH));
            }
        } elseif (mb_strlen($value) > mb_strlen($clean)) {
            throw new RequestException(sprintf('It is too long: %d characters at most.', mb_strlen($clean)));
        }
        if ('link' === $field['type'] && LinkCatalog::HOME !== $clean && 1 === preg_match(LinkCatalog::REFERENCE_PATTERN, $clean) && !($this->linkExists)($clean)) {
            throw new RequestException(vsprintf('There is no %s with the code "%s".', explode(':', $clean, 2)));
        }

        return $clean;
    }
}
