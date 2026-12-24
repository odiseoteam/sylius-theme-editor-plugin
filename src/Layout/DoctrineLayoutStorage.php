<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/**
 * @phpstan-import-type Document from LayoutStorageInterface
 *
 * @phpstan-type Stages array{live: array<string, Document>, draft: array<string, Document>, backup: array<string, Document>}
 */
final class DoctrineLayoutStorage implements LayoutStorageInterface
{
    private const TABLE = 'odiseo_theme_editor_layout';

    private const LIVE = 'live';

    private const DRAFT = 'draft';

    /** The draft there was before an assistant changed it. */
    private const BACKUP = 'backup';

    /** Goes with the backup: when the assistant made its last change, and the draft it left. */
    private const ASSISTANT_ZONE = '@assistant';

    private const ATTEMPTS = 5;

    public function __construct(
        private readonly Connection $connection,
        private readonly DoctrineLayoutHistory $history,
    ) {
    }

    public function live(LayoutScope $scope): array
    {
        return array_filter($this->load($scope, stages: [self::LIVE])[self::LIVE]);
    }

    public function working(LayoutScope $scope): array
    {
        $documents = $this->load($scope, stages: [self::LIVE, self::DRAFT]);

        return array_filter(array_replace($documents[self::LIVE], $documents[self::DRAFT]));
    }

    public function hasDraft(LayoutScope $scope): bool
    {
        return [] !== $this->load($scope, stages: [self::DRAFT])[self::DRAFT];
    }

    public function saveDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
    {
        $this->atomically(function () use ($scope, $documents, $baseRevisions): void {
            $this->saveOver($this->lock($scope, array_keys($documents)), $scope, $documents, $baseRevisions);
        });
    }

    public function saveAssistantDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
    {
        $this->atomically(function () use ($scope, $documents, $baseRevisions): void {
            $stored = $this->lock($scope);
            $revisions = $this->revisions($this->saveOver($stored, $scope, $documents, $baseRevisions));
            if ($revisions == $this->revisions($stored[self::DRAFT])) {
                return;
            }

            $backup = array_diff_key($stored[self::BACKUP], [self::ASSISTANT_ZONE => true]);
            // Someone else changed the draft since the assistant did: that is what to go back to.
            if (!$this->isAsTheAssistantLeftIt($stored)) {
                $backup = $stored[self::DRAFT];
            }

            $this->deleteStage($scope, self::BACKUP);
            // Back where it started: there is nothing to undo.
            if ($revisions == $this->revisions($backup)) {
                return;
            }
            foreach ($backup as $zone => $document) {
                $this->write($scope, $zone, self::BACKUP, $document, false);
            }
            $this->write($scope, self::ASSISTANT_ZONE, self::BACKUP, ['changedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'revisions' => $revisions], false);
        });
    }

    public function assistantRun(LayoutScope $scope): ?AssistantRun
    {
        $stored = $this->load($scope, stages: [self::DRAFT, self::BACKUP]);
        $changedAt = $stored[self::BACKUP][self::ASSISTANT_ZONE]['changedAt'] ?? null;

        return is_string($changedAt) ? new AssistantRun(new \DateTimeImmutable($changedAt), !$this->isAsTheAssistantLeftIt($stored), $this->draftRevision($stored)) : null;
    }

    public function undoAssistantRun(LayoutScope $scope, string $revision): void
    {
        $this->atomically(function () use ($scope, $revision): void {
            $stored = $this->lock($scope);
            if (!isset($stored[self::BACKUP][self::ASSISTANT_ZONE]) || $revision !== $this->draftRevision($stored)) {
                throw new LayoutConflictException([]);
            }

            $this->deleteStage($scope, self::DRAFT);
            $this->deleteStage($scope, self::BACKUP);
            foreach (array_diff_key($stored[self::BACKUP], [self::ASSISTANT_ZONE => true]) as $zone => $document) {
                $this->write($scope, $zone, self::DRAFT, $document, false);
            }
        });
    }

    public function publish(LayoutScope $scope, array $revisions, ?string $author = null): void
    {
        $this->atomically(function () use ($scope, $revisions, $author): void {
            $stored = $this->lock($scope);
            $this->checkRevisions(array_replace($stored[self::LIVE], $stored[self::DRAFT]), $revisions);

            foreach ($stored[self::DRAFT] as $zone => $document) {
                $isLive = isset($stored[self::LIVE][$zone]);
                if ([] !== $document) {
                    $this->write($scope, $zone, self::LIVE, $document, $isLive);
                } elseif ($isLive) {
                    $this->delete($scope, $zone, self::LIVE);
                }
                $this->delete($scope, $zone, self::DRAFT);
            }
            $this->deleteStage($scope, self::BACKUP);

            if ([] !== $stored[self::DRAFT]) {
                $live = array_filter(array_replace($stored[self::LIVE], $stored[self::DRAFT]));
                $this->history->record($scope, $stored[self::LIVE], $live, array_map('strval', array_keys($stored[self::DRAFT])), $author);
            }
        });
    }

    public function discard(LayoutScope $scope): void
    {
        $this->atomically(function () use ($scope): void {
            $this->deleteStage($scope, self::DRAFT);
            $this->deleteStage($scope, self::BACKUP);
        });
    }

    public function restore(LayoutScope $scope, array $documents, bool $replaceDraft): void
    {
        $this->atomically(function () use ($scope, $documents, $replaceDraft): void {
            $stored = $this->lock($scope);
            if ([] !== $stored[self::DRAFT] && !$replaceDraft) {
                throw new DraftExistsException('There are unpublished changes.');
            }

            $this->writeDraft($scope, $documents + array_fill_keys(array_keys($stored[self::LIVE] + $stored[self::DRAFT]), []), $stored);
            $this->deleteStage($scope, self::BACKUP);
        });
    }

    /**
     * Starts over when the database stops one of two people writing at once: a deadlock, or both
     * adding a zone that had no row to lock.
     *
     * @param \Closure(): void $operation
     */
    private function atomically(\Closure $operation): void
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                $this->connection->transactional($operation);

                return;
            } catch (RetryableException|UniqueConstraintViolationException $exception) {
                if (self::ATTEMPTS === $attempt) {
                    throw $exception;
                }
                // Not at the same time again.
                usleep(random_int(1, 20) * 1000 * $attempt);
            }
        }
    }

    /**
     * @param Stages $stored
     * @param array<string, Document> $documents
     * @param array<string, string> $baseRevisions
     *
     * @return array<string, Document> the draft that is left
     */
    private function saveOver(array $stored, LayoutScope $scope, array $documents, array $baseRevisions): array
    {
        $revisions = array_replace(array_fill_keys(array_keys($documents), ''), array_intersect_key($baseRevisions, $documents));
        $this->checkRevisions(array_replace($stored[self::LIVE], $stored[self::DRAFT]), $revisions, $documents);

        return $this->writeDraft($scope, $documents, $stored);
    }

    /** @param Stages $stored */
    private function draftRevision(array $stored): string
    {
        // Of the revisions: they do not depend on the order the database gives the keys in.
        $revisions = $this->revisions($stored[self::DRAFT]);
        ksort($revisions);

        return hash('xxh128', json_encode((object) $revisions, \JSON_THROW_ON_ERROR));
    }

    /** @param Stages $stored */
    private function isAsTheAssistantLeftIt(array $stored): bool
    {
        // The database may have reordered the keys.
        return ($stored[self::BACKUP][self::ASSISTANT_ZONE]['revisions'] ?? null) == $this->revisions($stored[self::DRAFT]);
    }

    /**
     * @param array<string, Document> $documents
     *
     * @return array<string, string>
     */
    private function revisions(array $documents): array
    {
        return array_map(DocumentRevision::of(...), $documents);
    }

    /**
     * @param array<string, Document> $current
     * @param array<string, string> $revisions the expected ones
     * @param array<string, Document> $documents what will replace them: the same content is no conflict
     */
    private function checkRevisions(array $current, array $revisions, array $documents = []): void
    {
        $conflicts = [];
        foreach ($revisions as $zone => $expected) {
            $revision = DocumentRevision::of($current[$zone] ?? []);
            if ($revision !== $expected && (!isset($documents[$zone]) || $revision !== DocumentRevision::of($documents[$zone]))) {
                $conflicts[$zone] = $revision;
            }
        }

        if ([] !== $conflicts) {
            throw new LayoutConflictException($conflicts);
        }
    }

    /**
     * Reads twice: in PostgreSQL, a read that waited for another transaction does not see the rows
     * that one added.
     *
     * @param list<string>|null $zones every zone when null
     *
     * @return Stages
     */
    private function lock(LayoutScope $scope, ?array $zones = null): array
    {
        $this->load($scope, $zones, lock: true);

        return $this->load($scope, $zones, lock: true);
    }

    /**
     * @param list<string>|null $zones every zone when null
     * @param list<string> $stages
     *
     * @return Stages empty documents included
     */
    private function load(LayoutScope $scope, ?array $zones = null, array $stages = [self::LIVE, self::DRAFT, self::BACKUP], bool $lock = false): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('zone', 'stage', 'document')
            ->from(self::TABLE)
            ->where('scope = :scope')
            ->andWhere('stage IN (:stages)')
            ->setParameter('scope', $scope->key)
            ->setParameter('stages', $stages, ArrayParameterType::STRING)
            ->orderBy('zone')
        ;
        if (null !== $zones) {
            $query->andWhere('zone IN (:zones)')->setParameter('zones', $zones, ArrayParameterType::STRING);
        }
        if ($lock) {
            $query->forUpdate();
        }

        $documents = [self::LIVE => [], self::DRAFT => [], self::BACKUP => []];
        /** @var array{zone: string, stage: 'live'|'draft'|'backup', document: string} $row */
        foreach ($query->executeQuery()->fetchAllAssociative() as $row) {
            /** @var Document $document */
            $document = json_decode($row['document'], true, flags: \JSON_THROW_ON_ERROR);
            $documents[$row['stage']][$row['zone']] = $document;
        }

        return $documents;
    }

    /**
     * A document equal to the live one is no draft.
     *
     * @param array<string, Document> $documents
     * @param Stages $stored
     *
     * @return array<string, Document> the draft that is left
     */
    private function writeDraft(LayoutScope $scope, array $documents, array $stored): array
    {
        $draft = $stored[self::DRAFT];
        foreach ($documents as $zone => $document) {
            $hasDraft = isset($stored[self::DRAFT][$zone]);
            if (DocumentRevision::of($document) !== DocumentRevision::of($stored[self::LIVE][$zone] ?? [])) {
                $this->write($scope, $zone, self::DRAFT, $document, $hasDraft);
                $draft[$zone] = $document;
            } elseif ($hasDraft) {
                $this->delete($scope, $zone, self::DRAFT);
                unset($draft[$zone]);
            }
        }

        return $draft;
    }

    /** @param Document $document */
    private function write(LayoutScope $scope, string $zone, string $stage, array $document, bool $exists): void
    {
        $key = ['scope' => $scope->key, 'zone' => $zone, 'stage' => $stage];
        $data = ['document' => json_encode($document, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)];

        $exists ? $this->connection->update(self::TABLE, $data, $key) : $this->connection->insert(self::TABLE, $key + $data);
    }

    private function delete(LayoutScope $scope, string $zone, string $stage): void
    {
        $this->connection->delete(self::TABLE, ['scope' => $scope->key, 'zone' => $zone, 'stage' => $stage]);
    }

    private function deleteStage(LayoutScope $scope, string $stage): void
    {
        $this->connection->delete(self::TABLE, ['scope' => $scope->key, 'stage' => $stage]);
    }
}
