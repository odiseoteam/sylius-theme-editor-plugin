<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Entity;

use Sylius\Component\Resource\Model\TimestampableTrait;
use Sylius\Component\Resource\Model\ToggleableTrait;
use Sylius\Component\Resource\Model\TranslatableTrait;
use Sylius\Component\Resource\Model\TranslationInterface;

class Page implements PageInterface
{
    use TimestampableTrait;
    use ToggleableTrait;
    use TranslatableTrait {
        __construct as private initializeTranslationsCollection;
        getTranslation as private doGetTranslation;
    }

    protected ?int $id = null;

    protected ?string $code = null;

    protected bool $hiddenFromSearch = false;

    public function __construct()
    {
        $this->initializeTranslationsCollection();
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): void
    {
        $this->code = $code;
    }

    public function isHiddenFromSearch(): bool
    {
        return $this->hiddenFromSearch;
    }

    public function setHiddenFromSearch(bool $hiddenFromSearch): void
    {
        $this->hiddenFromSearch = $hiddenFromSearch;
    }

    public function getTitle(): ?string
    {
        return $this->getTranslation()->getTitle();
    }

    public function getSlug(): ?string
    {
        return $this->getTranslation()->getSlug();
    }

    public function getContent(): ?string
    {
        return $this->getTranslation()->getContent();
    }

    public function getTranslation(?string $locale = null): TranslationInterface
    {
        /** @var PageTranslationInterface $translation */
        $translation = $this->doGetTranslation($locale);

        return $translation;
    }

    protected function createTranslation(): PageTranslationInterface
    {
        return new PageTranslation();
    }
}
