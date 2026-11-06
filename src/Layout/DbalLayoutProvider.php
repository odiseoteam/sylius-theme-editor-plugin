<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Loads the layout in one query, once per request. In preview, a hook with a draft uses the draft;
 * the others keep the live layout.
 */
final class DbalLayoutProvider implements LayoutProviderInterface, ResetInterface
{
    public const TABLE = 'odiseo_theme_editor_section';

    /** @var array<string, array<string, SectionOverride>>|null */
    private ?array $overrides = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly PreviewContext $previewContext,
        private readonly LayoutStats $stats,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getOverrides(): array
    {
        return $this->overrides ??= $this->load($this->previewContext->isPreview());
    }

    public function reset(): void
    {
        $this->overrides = null;
    }

    /** @return array<string, array<string, SectionOverride>> */
    private function load(bool $preview): array
    {
        $this->stats->addQuery();
        $stages = $preview ? [LayoutStage::LIVE, LayoutStage::DRAFT] : [LayoutStage::LIVE];

        try {
            /** @var list<array{stage: string, hook_name: string, name: string, type: string|null, priority: int|string|null, disabled: int|string, settings: string|null, props: string|null}> $rows */
            $rows = $this->connection->fetchAllAssociative(
                'SELECT stage, hook_name, name, type, priority, disabled, settings, props FROM ' . self::TABLE . ' WHERE stage IN (?)',
                [$stages],
                [ArrayParameterType::STRING],
            );
        } catch (DbalException $exception) {
            // A broken layout must never break the shop: render what is configured in code.
            $this->logger->error('Theme editor layout could not be loaded.', ['exception' => $exception]);

            return [];
        }

        $byStage = [LayoutStage::LIVE => [], LayoutStage::DRAFT => []];
        foreach ($rows as $row) {
            $byStage[$row['stage'] === LayoutStage::DRAFT ? LayoutStage::DRAFT : LayoutStage::LIVE][$row['hook_name']][$row['name']] = new SectionOverride(
                $row['hook_name'],
                $row['name'],
                $row['type'],
                null === $row['priority'] ? null : (int) $row['priority'],
                (bool) $row['disabled'],
                JsonColumn::decode($row['settings']),
                JsonColumn::decode($row['props']),
            );
        }

        return array_replace($byStage[LayoutStage::LIVE], $byStage[LayoutStage::DRAFT]);
    }
}
