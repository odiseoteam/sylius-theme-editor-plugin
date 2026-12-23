<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Mcp;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeOptions;

#[McpTool(
    name: 'get_theme_options',
    title: 'Get the sections and blocks of the theme',
    description: <<<'TEXT'
        Lists the types of sections and blocks a page can have, and which blocks each one accepts. Without "types" it is a summary; with them, it also describes their fields: type, options, limits and default. Ask for the types you are going to add or change before calling update_theme_page.
        Only these types exist: there is no way to write HTML, CSS or a new kind of section.
        TEXT,
    annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
)]
final class GetThemeOptions
{
    use AnswersTrait;

    public function __construct(
        private readonly AdministratorCheck $administratorCheck,
        private readonly ThemeOptions $options,
    ) {
    }

    /** @param list<string> $types */
    public function __invoke(
        #[Schema(description: 'The types of sections and blocks to describe with their fields, such as ["hero", "heading"].')]
        array $types = [],
        #[Schema(description: 'The code of the channel. The first one when left out.')]
        ?string $channel = null,
    ): string {
        return $this->answer(fn (): array => $this->options->list($channel, $types));
    }
}
