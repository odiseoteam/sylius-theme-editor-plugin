<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Doctrine\DBAL\Connection;

/**
 * Writes made by the editor. A hook's draft is a full copy of its layout; publishing replaces the live one.
 *
 * @phpstan-type Row array{name: string, type: string|null, priority: int|null, disabled: bool, settings: array<string, mixed>, props: array<string, mixed>}
 */
final class LayoutRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<Row> */
    public function findByHookAndStage(string $hook, string $stage): array
    {
        /** @var list<array{name: string, type: string|null, priority: int|string|null, disabled: int|string, settings: string|null, props: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT name, type, priority, disabled, settings, props FROM ' . DbalLayoutProvider::TABLE . ' WHERE hook_name = ? AND stage = ? ORDER BY id',
            [$hook, $stage],
        );

        return array_map(static fn (array $row): array => [
            'name' => $row['name'],
            'type' => $row['type'],
            'priority' => null === $row['priority'] ? null : (int) $row['priority'],
            'disabled' => (bool) $row['disabled'],
            'settings' => JsonColumn::decode($row['settings']),
            'props' => JsonColumn::decode($row['props']),
        ], $rows);
    }

    public function hasDraft(string $hook): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM ' . DbalLayoutProvider::TABLE . ' WHERE hook_name = ? AND stage = ? LIMIT 1',
            [$hook, LayoutStage::DRAFT],
        );
    }

    /** @param list<Row> $rows */
    public function replaceDraft(string $hook, array $rows): void
    {
        $this->connection->transactional(function (Connection $connection) use ($hook, $rows): void {
            $connection->delete(DbalLayoutProvider::TABLE, ['hook_name' => $hook, 'stage' => LayoutStage::DRAFT]);

            foreach ($rows as $row) {
                $connection->insert(DbalLayoutProvider::TABLE, [
                    'stage' => LayoutStage::DRAFT,
                    'hook_name' => $hook,
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'priority' => $row['priority'],
                    'disabled' => (int) $row['disabled'],
                    'settings' => JsonColumn::encode($row['settings']),
                    'props' => JsonColumn::encode($row['props']),
                ]);
            }
        });
    }

    public function publish(string $hook): void
    {
        $this->connection->transactional(function (Connection $connection) use ($hook): void {
            $connection->delete(DbalLayoutProvider::TABLE, ['hook_name' => $hook, 'stage' => LayoutStage::LIVE]);
            $connection->executeStatement(
                'INSERT INTO ' . DbalLayoutProvider::TABLE . ' (stage, hook_name, name, type, priority, disabled, settings, props)
                 SELECT ?, hook_name, name, type, priority, disabled, settings, props FROM ' . DbalLayoutProvider::TABLE . ' WHERE hook_name = ? AND stage = ?',
                [LayoutStage::LIVE, $hook, LayoutStage::DRAFT],
            );
            $connection->delete(DbalLayoutProvider::TABLE, ['hook_name' => $hook, 'stage' => LayoutStage::DRAFT]);
        });
    }

    public function discardDraft(string $hook): void
    {
        $this->connection->delete(DbalLayoutProvider::TABLE, ['hook_name' => $hook, 'stage' => LayoutStage::DRAFT]);
    }
}
