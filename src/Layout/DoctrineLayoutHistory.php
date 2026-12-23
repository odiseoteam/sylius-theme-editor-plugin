<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/**
 * Keeps a complete copy of each published design, so the old ones can be deleted without breaking
 * the rest.
 *
 * @phpstan-import-type Document from LayoutStorageInterface
 */
final class DoctrineLayoutHistory implements LayoutHistoryInterface
{
    private const TABLE = 'odiseo_theme_editor_version';

    private const LIMIT = 50;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function versions(LayoutScope $scope): array
    {
        /** @var list<array{version: int|string, published_at: string|null, author: string|null, zones: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT version, published_at, author, zones FROM ' . self::TABLE . ' WHERE scope = ? ORDER BY version DESC',
            [$scope->key],
        );

        return array_map(static function (array $row): LayoutVersion {
            /** @var list<string> $zones */
            $zones = json_decode($row['zones'], true, flags: \JSON_THROW_ON_ERROR);

            return new LayoutVersion(
                (int) $row['version'],
                null === $row['published_at'] ? null : new \DateTimeImmutable($row['published_at']),
                $row['author'],
                $zones,
            );
        }, $rows);
    }

    public function documents(LayoutScope $scope, int $id): ?array
    {
        /** @var string|false $documents */
        $documents = $this->connection->fetchOne('SELECT documents FROM ' . self::TABLE . ' WHERE scope = ? AND version = ?', [$scope->key, $id]);
        if (false === $documents) {
            return null;
        }
        /** @var array<string, Document> $decoded */
        $decoded = json_decode($documents, true, flags: \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * To be called in the transaction that publishes. Two people publishing at once would write the
     * same number: the database stops one of them, and publishing starts over.
     *
     * @param array<string, Document> $before what the shop showed until now
     * @param array<string, Document> $after
     * @param list<string> $zones the ones that changed
     */
    public function record(LayoutScope $scope, array $before, array $after, array $zones, ?string $author): void
    {
        /** @var int|string|null $last */
        $last = $this->connection->fetchOne('SELECT MAX(version) FROM ' . self::TABLE . ' WHERE scope = ?', [$scope->key]);
        $id = (int) $last;
        if (0 === $id) {
            $this->insert($scope, ++$id, null, null, [], $before);
        }
        $this->insert($scope, ++$id, new \DateTimeImmutable(), $author, $zones, $after);

        // The one without a date stays: it is the way back to the shop as it was.
        $this->connection->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE scope = ? AND version <= ? AND published_at IS NOT NULL', [$scope->key, $id - self::LIMIT]);
    }

    /**
     * @param list<string> $zones
     * @param array<string, Document> $documents
     */
    private function insert(LayoutScope $scope, int $id, ?\DateTimeImmutable $publishedAt, ?string $author, array $zones, array $documents): void
    {
        $this->connection->insert(self::TABLE, [
            'scope' => $scope->key,
            'version' => $id,
            'published_at' => $publishedAt,
            'author' => $author,
            'zones' => json_encode($zones, \JSON_THROW_ON_ERROR),
            'documents' => json_encode((object) $documents, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
        ], ['published_at' => Types::DATETIME_IMMUTABLE]);
    }
}
