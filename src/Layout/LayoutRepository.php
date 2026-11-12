<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Doctrine\DBAL\Connection;

/**
 * Reads and writes made by the editor. A hook's draft is a full copy of its layout; publishing replaces the live one.
 *
 * @phpstan-import-type Block from SectionOverride
 *
 * @phpstan-type Row array{name: string, type: string|null, priority: int|null, disabled: bool, settings: array<string, mixed>, props: array<string, mixed>, blocks: list<Block>}
 */
final class LayoutRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array<string, array<string, list<Row>>> rows by stage, then hook, in insertion order */
    public function all(): array
    {
        /** @var list<array{stage: string, hook_name: string, name: string, type: string|null, priority: int|string|null, disabled: int|string, settings: string|null, props: string|null, blocks: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT stage, hook_name, name, type, priority, disabled, settings, props, blocks FROM ' . DbalLayoutProvider::TABLE . ' ORDER BY id',
        );

        $result = [];
        foreach ($rows as $row) {
            /** @var array<string, mixed> $settings */
            $settings = JsonColumn::decode($row['settings']);
            /** @var array<string, mixed> $props */
            $props = JsonColumn::decode($row['props']);

            $result[$row['stage']][$row['hook_name']][] = [
                'name' => $row['name'],
                'type' => $row['type'],
                'priority' => null === $row['priority'] ? null : (int) $row['priority'],
                'disabled' => (bool) $row['disabled'],
                'settings' => $settings,
                'props' => $props,
                'blocks' => JsonColumn::blocks(JsonColumn::decode($row['blocks'])),
            ];
        }

        return $result;
    }

    /** @param array<string, list<Row>> $rowsByHook */
    public function replaceDrafts(array $rowsByHook): void
    {
        $this->connection->transactional(function (Connection $connection) use ($rowsByHook): void {
            foreach ($rowsByHook as $hook => $rows) {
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
                        'blocks' => JsonColumn::encode($row['blocks']),
                    ]);
                }
            }
        });
    }

    /** @return list<string> hooks that have a draft */
    public function draftHooks(): array
    {
        /** @var list<string> $hooks */
        $hooks = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT hook_name FROM ' . DbalLayoutProvider::TABLE . ' WHERE stage = ?',
            [LayoutStage::DRAFT],
        );

        return $hooks;
    }

    /** @param list<string> $hooks */
    public function publish(array $hooks): void
    {
        $this->connection->transactional(function (Connection $connection) use ($hooks): void {
            foreach ($hooks as $hook) {
                $connection->delete(DbalLayoutProvider::TABLE, ['hook_name' => $hook, 'stage' => LayoutStage::LIVE]);
                $connection->update(DbalLayoutProvider::TABLE, ['stage' => LayoutStage::LIVE], ['hook_name' => $hook, 'stage' => LayoutStage::DRAFT]);
            }
        });
    }

    /** @param list<string> $hooks */
    public function discard(array $hooks): void
    {
        $this->connection->transactional(function (Connection $connection) use ($hooks): void {
            foreach ($hooks as $hook) {
                $connection->delete(DbalLayoutProvider::TABLE, ['hook_name' => $hook, 'stage' => LayoutStage::DRAFT]);
            }
        });
    }
}
