<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/** @phpstan-import-type Document from LayoutStorageInterface */
final class DoctrineLayoutStorage implements LayoutStorageInterface
{
    private const TABLE = 'odiseo_theme_editor_layout';

    private const LIVE = 'live';

    private const DRAFT = 'draft';

    public function __construct(private readonly Connection $connection)
    {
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
        $zones = array_keys($documents);

        try {
            $this->connection->transactional(function () use ($scope, $zones, $documents, $baseRevisions): void {
                $stored = $this->load($scope, $zones, lock: true);
                $this->checkRevisions(array_replace($stored[self::LIVE], $stored[self::DRAFT]), $documents, $baseRevisions);

                foreach ($documents as $zone => $document) {
                    $hasDraft = isset($stored[self::DRAFT][$zone]);
                    if (DocumentRevision::of($document) !== DocumentRevision::of($stored[self::LIVE][$zone] ?? [])) {
                        $this->write($scope, $zone, self::DRAFT, $document, $hasDraft);
                    } elseif ($hasDraft) {
                        $this->delete($scope, $zone, self::DRAFT);
                    }
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Two first drafts of a zone at once: there was no row to lock yet.
            $current = $this->load($scope, $zones);

            throw new LayoutConflictException(
                array_map(DocumentRevision::of(...), array_replace($current[self::LIVE], $current[self::DRAFT])),
                $exception,
            );
        }
    }

    public function publish(LayoutScope $scope): void
    {
        $this->connection->transactional(function () use ($scope): void {
            $stored = $this->load($scope, lock: true);
            foreach ($stored[self::DRAFT] as $zone => $document) {
                $isLive = isset($stored[self::LIVE][$zone]);
                if ([] !== $document) {
                    $this->write($scope, $zone, self::LIVE, $document, $isLive);
                } elseif ($isLive) {
                    $this->delete($scope, $zone, self::LIVE);
                }
                $this->delete($scope, $zone, self::DRAFT);
            }
        });
    }

    public function discard(LayoutScope $scope): void
    {
        $this->connection->delete(self::TABLE, ['scope' => $scope->key, 'stage' => self::DRAFT]);
    }

    /**
     * @param array<string, Document> $current
     * @param array<string, Document> $documents
     * @param array<string, string> $baseRevisions
     */
    private function checkRevisions(array $current, array $documents, array $baseRevisions): void
    {
        $conflicts = [];
        foreach ($documents as $zone => $document) {
            $revision = DocumentRevision::of($current[$zone] ?? []);
            if ($revision !== ($baseRevisions[$zone] ?? '') && $revision !== DocumentRevision::of($document)) {
                $conflicts[$zone] = $revision;
            }
        }

        if ([] !== $conflicts) {
            throw new LayoutConflictException($conflicts);
        }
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
