<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/**
 * Keeps a document per zone: a hook of the shop, or the theme settings. A document holds only what
 * differs from the code; an empty one, or none, means "as configured in code".
 *
 * @phpstan-type Document array<string, mixed>
 */
interface LayoutStorageInterface
{
    /** The zone of the theme settings; every other zone is a hook. */
    public const THEME_ZONE = '@theme';

    /** @return array<string, Document> what the shop shows, by zone */
    public function live(LayoutScope $scope): array;

    /** @return array<string, Document> what is being edited: the draft of each zone, or its live document */
    public function working(LayoutScope $scope): array;

    public function hasDraft(LayoutScope $scope): bool;

    /**
     * @param array<string, Document> $documents by zone
     * @param array<string, string> $baseRevisions the revision each document was edited from; none for a zone nobody had changed
     *
     * @throws LayoutConflictException when a zone changed meanwhile; none of them is saved
     */
    public function saveDraft(LayoutScope $scope, array $documents, array $baseRevisions): void;

    /**
     * Publishes every zone of the draft, and keeps the result as a version when there was any.
     *
     * @param array<string, string> $revisions the revision of each zone the person publishing is looking at
     * @param string|null $author who publishes, as the history shows it
     *
     * @throws LayoutConflictException when one of those changed meanwhile; nothing is published
     */
    public function publish(LayoutScope $scope, array $revisions, ?string $author = null): void;

    public function discard(LayoutScope $scope): void;

    /**
     * Turns a whole design into the draft. A zone it does not have goes back to what the code says.
     *
     * @param array<string, Document> $documents by zone
     *
     * @throws DraftExistsException when there is a draft and it is not to be replaced; nothing changes
     */
    public function restore(LayoutScope $scope, array $documents, bool $replaceDraft): void;

    /**
     * Saves what an assistant changed, as saveDraft() does. The draft there was before it started is
     * kept, until the draft is published, discarded or replaced.
     *
     * @param array<string, Document> $documents by zone
     * @param array<string, string> $baseRevisions the revision each document was edited from; none for a zone nobody had changed
     *
     * @throws LayoutConflictException when a zone changed meanwhile; none of them is saved
     */
    public function saveAssistantDraft(LayoutScope $scope, array $documents, array $baseRevisions): void;

    /** Null when no assistant changed the draft. */
    public function assistantRun(LayoutScope $scope): ?AssistantRun;

    /**
     * Brings back the draft there was before the assistant, or none.
     *
     * @param string $revision the one of the run that was seen: undoing takes away everything done since
     *
     * @throws LayoutConflictException when it is not that one anymore; nothing changes
     */
    public function undoAssistantRun(LayoutScope $scope, string $revision): void;
}
