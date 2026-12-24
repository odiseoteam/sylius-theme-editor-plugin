<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

/** What an assistant asked for cannot be done. The message tells it why, and what it can ask for. */
class RequestException extends \InvalidArgumentException
{
    /** @param array<string> $known */
    public static function unknown(string $what, string $name, array $known): self
    {
        return new self(sprintf('There is no %s "%s". Use one of: %s.', $what, $name, implode(', ', $known)));
    }
}
