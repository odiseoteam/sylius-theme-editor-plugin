<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

/**
 * Something in what an assistant wants to change is wrong. Nothing was saved.
 *
 * @phpstan-type Problem array{change?: int, field?: string, message: string}
 */
final class InvalidChangesException extends RequestException
{
    /** @param non-empty-list<Problem> $errors by the position of each change */
    public function __construct(public readonly array $errors)
    {
        $lines = array_map(static function (array $error): string {
            $where = array_filter([isset($error['change']) ? 'change ' . $error['change'] : '', $error['field'] ?? '']);

            return '- ' . ([] === $where ? '' : implode(', ', $where) . ': ') . $error['message'];
        }, $errors);

        parent::__construct("Nothing was saved. Correct this and send everything again:\n" . implode("\n", $lines));
    }
}
