<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Sylius\Component\Resource\Model\ResourceInterface;
use Sylius\Component\Resource\Model\TranslationInterface;

interface PageTranslationInterface extends ResourceInterface, TranslationInterface
{
    public function getTitle(): ?string;

    public function setTitle(?string $title): void;

    public function getSlug(): ?string;

    public function setSlug(?string $slug): void;

    public function getContent(): ?string;

    public function setContent(?string $content): void;
}
