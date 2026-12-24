<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Saves the shop the query: what is live changes only when someone publishes. */
final class CachedLayoutStorage implements LayoutStorageInterface
{
    /**
     * Publishing deletes the entry. A request that read the layout just before may still write it
     * back just after: this is how long that can last.
     */
    private const LIFETIME = 300;

    public function __construct(
        private readonly LayoutStorageInterface $inner,
        private readonly CacheInterface $cache,
    ) {
    }

    public function live(LayoutScope $scope): array
    {
        return $this->cache->get($this->key($scope), function (ItemInterface $item) use ($scope): array {
            $item->expiresAfter(self::LIFETIME);

            return $this->inner->live($scope);
        });
    }

    public function working(LayoutScope $scope): array
    {
        return $this->inner->working($scope);
    }

    public function hasDraft(LayoutScope $scope): bool
    {
        return $this->inner->hasDraft($scope);
    }

    public function saveDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
    {
        $this->inner->saveDraft($scope, $documents, $baseRevisions);
    }

    public function publish(LayoutScope $scope, array $revisions, ?string $author = null): void
    {
        $this->inner->publish($scope, $revisions, $author);
        $this->cache->delete($this->key($scope));
    }

    public function discard(LayoutScope $scope): void
    {
        $this->inner->discard($scope);
    }

    public function restore(LayoutScope $scope, array $documents, bool $replaceDraft): void
    {
        $this->inner->restore($scope, $documents, $replaceDraft);
    }

    public function saveAssistantDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
    {
        $this->inner->saveAssistantDraft($scope, $documents, $baseRevisions);
    }

    public function assistantRun(LayoutScope $scope): ?AssistantRun
    {
        return $this->inner->assistantRun($scope);
    }

    public function undoAssistantRun(LayoutScope $scope, string $revision): void
    {
        $this->inner->undoAssistantRun($scope, $revision);
    }

    /** Hashed: a scope holds characters a cache key does not admit. */
    private function key(LayoutScope $scope): string
    {
        return 'odiseo_theme_editor.layout.' . hash('xxh128', $scope->key);
    }
}
