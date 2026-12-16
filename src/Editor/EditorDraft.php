<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;

/**
 * What the editor asks to save, already validated.
 *
 * @phpstan-import-type Document from LayoutStorageInterface
 */
final class EditorDraft
{
    /**
     * @param array<string, Document> $documents by zone
     * @param array<string, string> $revisions the revision each zone was edited from
     */
    public function __construct(
        public readonly array $documents,
        public readonly array $revisions,
    ) {
    }
}
