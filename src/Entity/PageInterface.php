<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Entity;

use Sylius\Component\Resource\Model\CodeAwareInterface;
use Sylius\Component\Resource\Model\ResourceInterface;
use Sylius\Component\Resource\Model\TimestampableInterface;
use Sylius\Component\Resource\Model\ToggleableInterface;
use Sylius\Component\Resource\Model\TranslatableInterface;
use Sylius\Component\Resource\Model\TranslationInterface;

/** A content page of the shop: its title and body are written in the admin, its layout in the editor. */
interface PageInterface extends ResourceInterface, CodeAwareInterface, ToggleableInterface, TranslatableInterface, TimestampableInterface
{
    public function isHiddenFromSearch(): bool;

    public function setHiddenFromSearch(bool $hiddenFromSearch): void;

    public function getTitle(): ?string;

    public function getSlug(): ?string;

    public function getContent(): ?string;

    /** @return PageTranslationInterface */
    public function getTranslation(?string $locale = null): TranslationInterface;
}
