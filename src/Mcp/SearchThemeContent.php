<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Mcp;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ContentFinder;

#[McpTool(
    name: 'search_theme_content',
    title: 'Search links and images for the theme',
    description: <<<'TEXT'
        Finds what the links and the images of the theme can point to: products, categories, content pages, and the images already in the library. Each result has the "value" to write in the field. Images cannot be uploaded from here: a person adds them in the theme editor.
        TEXT,
    annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
)]
final class SearchThemeContent
{
    use AnswersTrait;

    public function __construct(
        private readonly AdministratorCheck $administratorCheck,
        private readonly ContentFinder $finder,
    ) {
    }

    public function __invoke(
        #[Schema(description: 'What to look for. A "taxon" is a category.', enum: ['product', 'taxon', 'page', 'image'])]
        string $type,
        #[Schema(description: 'Part of its name. Everything, up to a limit, when left out.')]
        string $query = '',
        #[Schema(description: 'The language of the names. The default one of the channel when left out.')]
        ?string $language = null,
        #[Schema(description: 'The code of the channel. The first one when left out.')]
        ?string $channel = null,
    ): string {
        return $this->answer(fn (): array => ['results' => $this->finder->search($channel, $type, $query, $language)]);
    }
}
