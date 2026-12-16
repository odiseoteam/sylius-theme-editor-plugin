<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/**
 * Identifies the content of a document, to tell whether it changed since someone started editing it.
 * Taken from the content rather than counted, so a discarded draft never brings back an old number.
 */
final class DocumentRevision
{
    /** @param array<mixed> $document */
    public static function of(array $document): string
    {
        return [] === $document ? '' : hash('xxh128', json_encode(self::sort($document), \JSON_THROW_ON_ERROR));
    }

    /**
     * The database may reorder the keys of an object; the order of a list means something.
     *
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private static function sort(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(static fn (mixed $item): mixed => is_array($item) ? self::sort($item) : $item, $value);
    }
}
