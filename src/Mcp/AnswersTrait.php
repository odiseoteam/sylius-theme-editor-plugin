<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Mcp;

use Mcp\Exception\ToolCallException;
use Odiseo\SyliusThemeEditorPlugin\Assistant\RequestException;

trait AnswersTrait
{
    /**
     * @param \Closure(): array<mixed> $task
     *
     * @return string compact JSON: what an assistant reads takes room from the rest of the conversation
     *
     * @throws ToolCallException the only one whose message reaches the assistant
     */
    private function answer(\Closure $task): string
    {
        ($this->administratorCheck)();

        try {
            return json_encode($task(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        } catch (RequestException $exception) {
            throw new ToolCallException($exception->getMessage(), previous: $exception);
        }
    }
}
