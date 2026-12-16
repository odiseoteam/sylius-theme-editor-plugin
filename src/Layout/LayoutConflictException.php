<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

/** A zone changed since the one being saved was loaded. Nothing was saved. */
final class LayoutConflictException extends \RuntimeException
{
    /** @param array<string, string> $revisions the current revision of each zone that changed */
    public function __construct(public readonly array $revisions, ?\Throwable $previous = null)
    {
        parent::__construct(sprintf('Changed meanwhile: %s.', implode(', ', array_keys($revisions))), 0, $previous);
    }
}
