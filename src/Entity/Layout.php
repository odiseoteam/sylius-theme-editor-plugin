<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Entity;

/** Maps the layout table so Doctrine knows its schema. It is read and written through LayoutStorageInterface. */
class Layout
{
    protected string $scope = '';

    protected string $zone = '';

    protected string $stage = '';

    /** @var array<string, mixed> */
    protected array $document = [];
}
