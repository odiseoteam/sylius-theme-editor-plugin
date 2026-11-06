<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Symfony\Contracts\Service\ResetInterface;

/** Per-request cost of applying the layout, exposed in a response header by the POC. */
final class LayoutStats implements ResetInterface
{
    private int $hooks = 0;

    private int $queries = 0;

    private int $nanoseconds = 0;

    public function addHook(int $nanoseconds): void
    {
        ++$this->hooks;
        $this->nanoseconds += $nanoseconds;
    }

    public function addQuery(): void
    {
        ++$this->queries;
    }

    public function summary(): string
    {
        return sprintf('hooks=%d; queries=%d; ms=%.3f', $this->hooks, $this->queries, $this->nanoseconds / 1e6);
    }

    public function reset(): void
    {
        $this->hooks = $this->queries = $this->nanoseconds = 0;
    }
}
