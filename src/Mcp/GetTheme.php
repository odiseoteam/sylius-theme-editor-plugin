<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Mcp;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeReader;

#[McpTool(
    name: 'get_theme',
    title: 'Get the theme',
    description: <<<'TEXT'
        Reads the design of the storefront: its channels, languages and pages, the theme settings (colors, fonts, logo, corners) with their limits, and the one-click styles. Call it first when asked to change how the shop looks or what its pages say.
        Everything is read from the draft: what the shop shows only changes when a person publishes. "settings" has only what somebody set; "default" is what the shop uses otherwise.
        TEXT,
    annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
)]
final class GetTheme
{
    use AnswersTrait;

    public function __construct(
        private readonly AdministratorCheck $administratorCheck,
        private readonly ThemeReader $reader,
    ) {
    }

    public function __invoke(
        #[Schema(description: 'The code of the channel. The first one when left out; the answer lists them all.')]
        ?string $channel = null,
    ): string {
        return $this->answer(fn (): array => $this->reader->theme($channel));
    }
}
