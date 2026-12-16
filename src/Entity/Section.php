<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Entity;

/** Maps the layout table so Doctrine manages its schema. It is read and written through DBAL. */
class Section
{
    protected ?int $id = null;

    protected string $stage = '';

    protected string $hookName = '';

    protected string $name = '';

    protected ?string $type = null;

    protected ?int $priority = null;

    protected bool $disabled = false;

    /** @var array<string, mixed>|null */
    protected ?array $settings = null;

    /** @var array<string, mixed>|null */
    protected ?array $props = null;

    /** @var array<mixed>|null */
    protected ?array $blocks = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}
