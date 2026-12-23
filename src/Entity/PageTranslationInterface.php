<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Entity;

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

    /** The title search engines show; null for the one of the page. */
    public function getMetaTitle(): ?string;

    public function setMetaTitle(?string $metaTitle): void;

    /** Null for the beginning of the body. */
    public function getMetaDescription(): ?string;

    public function setMetaDescription(?string $metaDescription): void;

    /** When a text of this language changed; the page's own date does not notice. */
    public function getUpdatedAt(): ?\DateTimeInterface;
}
