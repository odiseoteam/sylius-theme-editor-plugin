<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Entity;

/** Maps the version table so Doctrine knows its schema. It is written by DoctrineLayoutHistory. */
class LayoutVersion
{
    protected string $scope = '';

    protected int $version = 0;

    protected ?\DateTimeInterface $publishedAt = null;

    protected ?string $author = null;

    /** @var list<string> */
    protected array $zones = [];

    /** @var array<string, array<string, mixed>> */
    protected array $documents = [];
}
