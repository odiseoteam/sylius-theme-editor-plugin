<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Mcp;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeWriter;

#[McpTool(
    name: 'update_theme_settings',
    title: 'Change the theme settings',
    description: <<<'TEXT'
        Changes the settings of the whole storefront in the draft: colors, fonts, logo, corners. Customers see nothing until a person publishes it in the theme editor: say so, with the "editorUrl" of the answer. There is no tool to publish.
        The settings, their limits and the styles are in get_theme. What is not mentioned stays as it is, except with a "style", which replaces every color, font and shape; "values" goes over it. If a value is wrong nothing is saved, and the answer says what to correct. Keep enough contrast between each background and its text.
        TEXT,
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
)]
final class UpdateThemeSettings
{
    use AnswersTrait;

    public function __construct(
        private readonly AdministratorCheck $administratorCheck,
        private readonly ThemeWriter $writer,
    ) {
    }

    /** @param array<string, mixed> $values */
    public function __invoke(
        // An empty object gets to the validation as an empty array.
        #[Schema(definition: ['type' => ['object', 'array'], 'description' => 'The value of each setting to change, by its name. Null goes back to the one of the shop.'])]
        array $values = [],
        #[Schema(description: 'The code of a one-click style to start from.')]
        ?string $style = null,
        #[Schema(description: 'The code of the channel. The first one when left out.')]
        ?string $channel = null,
    ): string {
        return $this->answer(fn (): array => ['next' => UpdateThemePage::SAVED] + $this->writer->changeSettings($channel, $values, $style));
    }
}
