<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Loads the layout once per request: what is being edited in preview, what is published otherwise.
 *
 * @phpstan-import-type Document from LayoutStorageInterface
 */
final class LayoutProvider implements LayoutProviderInterface, ResetInterface
{
    /** @var array<string, Document>|null */
    private ?array $documents = null;

    /** @var array<string, ZoneLayout|null> */
    private array $zones = [];

    public function __construct(
        private readonly LayoutStorageInterface $storage,
        private readonly LayoutScopeResolverInterface $scopes,
        private readonly PreviewContext $previewContext,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getZone(string $zone): ?ZoneLayout
    {
        if (!array_key_exists($zone, $this->zones)) {
            $document = $this->documents()[$zone] ?? null;
            $this->zones[$zone] = null === $document ? null : ZoneLayout::fromDocument($document);
        }

        return $this->zones[$zone];
    }

    public function getThemeSettings(): array
    {
        /** @var array<string, mixed> $settings */
        $settings = $this->documents()[LayoutStorageInterface::THEME_ZONE]['settings'] ?? [];

        return $settings;
    }

    /** For this request only: the section picker renders its thumbnails through a hook of their own. */
    public function addTransient(string $zone, ZoneLayout $layout): void
    {
        $this->zones[$zone] = $layout;
    }

    public function reset(): void
    {
        $this->documents = null;
        $this->zones = [];
    }

    /** @return array<string, Document> */
    private function documents(): array
    {
        return $this->documents ??= $this->load();
    }

    /** @return array<string, Document> */
    private function load(): array
    {
        $scope = $this->scopes->current();
        if (null === $scope) {
            return [];
        }

        try {
            return $this->previewContext->isPreview() ? $this->storage->working($scope) : $this->storage->live($scope);
        } catch (\Throwable $exception) {
            // A broken layout must never break the shop: render what is configured in code.
            $this->logger->error('The theme editor layout could not be loaded.', ['exception' => $exception]);

            return [];
        }
    }
}
