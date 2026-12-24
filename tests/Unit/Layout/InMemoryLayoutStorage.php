<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\AssistantRun;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/** Counts how often each stage is read. */
final class InMemoryLayoutStorage implements LayoutStorageInterface
{
    public int $liveReads = 0;

    public int $workingReads = 0;

    /**
     * @param array<string, array<string, mixed>> $live
     * @param array<string, array<string, mixed>> $draft
     */
    public function __construct(private array $live = [], private array $draft = [])
    {
    }

    public function live(LayoutScope $scope): array
    {
        ++$this->liveReads;

        return $this->live;
    }

    public function working(LayoutScope $scope): array
    {
        ++$this->workingReads;

        return array_filter(array_replace($this->live, $this->draft));
    }

    public function hasDraft(LayoutScope $scope): bool
    {
        return [] !== $this->draft;
    }

    public function saveDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
    {
        $this->draft = array_replace($this->draft, $documents);
    }

    public function publish(LayoutScope $scope, array $revisions, ?string $author = null): void
    {
        $this->live = array_filter(array_replace($this->live, $this->draft));
        $this->draft = [];
    }

    public function discard(LayoutScope $scope): void
    {
        $this->draft = [];
    }

    public function restore(LayoutScope $scope, array $documents, bool $replaceDraft): void
    {
        $this->draft = $documents;
    }

    public function saveAssistantDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
    {
        $this->saveDraft($scope, $documents, $baseRevisions);
    }

    public function assistantRun(LayoutScope $scope): ?AssistantRun
    {
        return null;
    }

    public function undoAssistantRun(LayoutScope $scope, string $revision): void
    {
    }
}
