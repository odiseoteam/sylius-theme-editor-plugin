<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/** @phpstan-import-type Document from LayoutStorageInterface */
final class DoctrineLayoutStorage implements LayoutStorageInterface
{
    private const TABLE = 'odiseo_theme_editor_layout';

    private const LIVE = 'live';

    private const DRAFT = 'draft';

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
        $documents = $this->load($scope);

        return array_filter(array_replace($documents[self::LIVE], $documents[self::DRAFT]));
    }

    public function hasDraft(LayoutScope $scope): bool
    {
        return [] !== $this->load($scope, stages: [self::DRAFT])[self::DRAFT];
    }

    public function saveDraft(LayoutScope $scope, array $documents, array $baseRevisions): void
    {
        $this->atomically(function () use ($scope, $documents, $baseRevisions): void {
            $stored = $this->lock($scope, array_keys($documents));
            $revisions = array_replace(array_fill_keys(array_keys($documents), ''), array_intersect_key($baseRevisions, $documents));
            $this->checkRevisions(array_replace($stored[self::LIVE], $stored[self::DRAFT]), $revisions, $documents);

            $this->writeDraft($scope, $documents, $stored);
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

            if ([] !== $stored[self::DRAFT]) {
                $live = array_filter(array_replace($stored[self::LIVE], $stored[self::DRAFT]));
                $this->history->record($scope, $stored[self::LIVE], $live, array_map('strval', array_keys($stored[self::DRAFT])), $author);
            }
        });
    }

    public function discard(LayoutScope $scope): void
    {
        $this->connection->delete(self::TABLE, ['scope' => $scope->key, 'stage' => self::DRAFT]);
    }

    public function restore(LayoutScope $scope, array $documents, bool $replaceDraft): void
    {
        $this->atomically(function () use ($scope, $documents, $replaceDraft): void {
            $stored = $this->lock($scope);
            if ([] !== $stored[self::DRAFT] && !$replaceDraft) {
                throw new DraftExistsException('There are unpublished changes.');
            }

            $this->writeDraft($scope, $documents + array_fill_keys(array_keys($stored[self::LIVE] + $stored[self::DRAFT]), []), $stored);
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
     * @return array{live: array<string, Document>, draft: array<string, Document>}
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
     * @return array{live: array<string, Document>, draft: array<string, Document>} empty documents included
     */
    private function load(LayoutScope $scope, ?array $zones = null, array $stages = [self::LIVE, self::DRAFT], bool $lock = false): array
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

        $documents = [self::LIVE => [], self::DRAFT => []];
        /** @var array{zone: string, stage: string, document: string} $row */
        foreach ($query->executeQuery()->fetchAllAssociative() as $row) {
            /** @var Document $document */
            $document = json_decode($row['document'], true, flags: \JSON_THROW_ON_ERROR);
            $documents[self::DRAFT === $row['stage'] ? self::DRAFT : self::LIVE][$row['zone']] = $document;
        }

        return $documents;
    }

    /**
     * A document equal to the live one is no draft.
     *
     * @param array<string, Document> $documents
     * @param array{live: array<string, Document>, draft: array<string, Document>} $stored
     */
    private function writeDraft(LayoutScope $scope, array $documents, array $stored): void
    {
        foreach ($documents as $zone => $document) {
            $hasDraft = isset($stored[self::DRAFT][$zone]);
            if (DocumentRevision::of($document) !== DocumentRevision::of($stored[self::LIVE][$zone] ?? [])) {
                $this->write($scope, $zone, self::DRAFT, $document, $hasDraft);
            } elseif ($hasDraft) {
                $this->delete($scope, $zone, self::DRAFT);
            }
        }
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
}
