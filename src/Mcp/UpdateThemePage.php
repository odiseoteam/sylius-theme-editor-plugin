<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Mcp;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ChangeSet;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeWriter;

#[McpTool(
    name: 'update_theme_page',
    title: 'Change a page of the theme',
    description: <<<'TEXT'
        Changes the draft of a storefront page. Customers see nothing until a person publishes it in the theme editor: say so, with the "editorUrl" of the answer. There is no tool to publish.
        Read the page first with get_theme_page, and the fields of the types with get_theme_options. The changes run in order; what they do not mention stays as it is. If one is wrong, none is saved, and the answer says what to correct.
        - add: "type", and a place. "values" sets its fields, "name" how the editor lists it, and "blocks" its blocks, each with "type", "values", "name" and "blocks". Without "blocks" it brings sample ones. Only in the default language.
        - update: "key", and any of "values", "visible" and "name". A field set to null goes back to its default.
        - move: "key" and a place.
        - remove: "key". Core sections cannot be removed: hide them with "visible": false.
        A place is one of "after" or "before", with the key of a section or block, or "parent", to go last inside that key. A new section without a place goes last in the page.
        TEXT,
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
)]
final class UpdateThemePage
{
    use AnswersTrait;

    public const SAVED = 'Saved in the draft. Ask a person to review and publish it in the theme editor.';

    /** An empty object gets to the validation as an empty array. */
    private const VALUES = ['type' => ['object', 'array'], 'description' => 'The value of each field, by its name.'];

    private const CHANGE = [
        'type' => 'object',
        'properties' => [
            'action' => ['type' => 'string', 'enum' => ['add', 'update', 'move', 'remove']],
            'key' => ['type' => 'string', 'description' => 'The section or block to update, move or remove.'],
            'type' => ['type' => 'string', 'description' => 'The type of section or block to add.'],
            'after' => ['type' => 'string', 'description' => 'The key of what goes right before it.'],
            'before' => ['type' => 'string', 'description' => 'The key of what goes right after it.'],
            'parent' => ['type' => 'string', 'description' => 'The key of what it goes inside of, last.'],
            'values' => self::VALUES,
            'blocks' => [
                'type' => 'array',
                'description' => 'The blocks of what is added, in order. They can have blocks too.',
                'items' => ['type' => 'object', 'properties' => ['type' => ['type' => 'string'], 'values' => self::VALUES, 'name' => ['type' => ['string', 'null']], 'blocks' => ['type' => 'array', 'items' => ['type' => 'object']]], 'required' => ['type']],
            ],
            'visible' => ['type' => 'boolean'],
            'name' => ['type' => ['string', 'null']],
        ],
        'required' => ['action'],
    ];

    public function __construct(
        private readonly AdministratorCheck $administratorCheck,
        private readonly ThemeWriter $writer,
    ) {
    }

    /** @param list<array<string, mixed>> $changes */
    public function __invoke(
        #[Schema(description: 'The code of the page, such as "home".')]
        string $page,
        #[Schema(description: 'The "revision" of the page when you read it.')]
        string $revision,
        #[Schema(description: 'What to change.', items: self::CHANGE, minItems: 1, maxItems: ChangeSet::LIMIT)]
        array $changes,
        #[Schema(description: 'The language the texts are written in, such as "es_ES". The default one of the channel when left out. In another one, only the texts, links and images can change.')]
        ?string $language = null,
        #[Schema(description: 'The code of the channel. The first one when left out.')]
        ?string $channel = null,
    ): string {
        return $this->answer(fn (): array => ['next' => self::SAVED] + array_filter($this->writer->changePage($channel, $page, $revision, $changes, $language)));
    }
}
