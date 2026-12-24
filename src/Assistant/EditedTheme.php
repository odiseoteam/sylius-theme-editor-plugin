<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Sylius\Component\Core\Model\ChannelInterface;

/**
 * The theme of a channel, with what can be asked of it.
 *
 * @phpstan-import-type Page from SectionCatalog
 */
final readonly class EditedTheme
{
    /** @param array<string, string> $locales name by code, the default one first */
    public function __construct(
        public ChannelInterface $channel,
        public LayoutScope $scope,
        public SectionCatalog $catalog,
        public array $locales,
    ) {
    }

    public function defaultLocale(): ?string
    {
        return array_key_first($this->locales);
    }

    /**
     * @param string|null $code the default one when null
     *
     * @throws RequestException
     */
    public function locale(?string $code): ?string
    {
        if (null !== $code && !isset($this->locales[$code])) {
            throw RequestException::unknown('language', $code, array_keys($this->locales));
        }

        return $code ?? $this->defaultLocale();
    }

    /**
     * @return Page
     *
     * @throws RequestException
     */
    public function page(string $code): array
    {
        return $this->catalog->getPage($code) ?? throw RequestException::unknown('page', $code, array_keys($this->catalog->getPages()));
    }
}
