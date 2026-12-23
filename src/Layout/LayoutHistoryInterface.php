<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;

/** @phpstan-import-type Document from LayoutStorageInterface */
interface LayoutHistoryInterface
{
    /** @return list<LayoutVersion> the newest first; it is the one the shop shows */
    public function versions(LayoutScope $scope): array;

    /** @return array<string, Document>|null the whole design, by zone; null when there is no such version */
    public function documents(LayoutScope $scope, int $id): ?array;
}
