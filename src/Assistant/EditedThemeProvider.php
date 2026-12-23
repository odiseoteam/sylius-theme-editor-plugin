<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorChannelProvider;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorLocaleProvider;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;

final class EditedThemeProvider
{
    public function __construct(
        private readonly EditorChannelProvider $channels,
        private readonly EditorLocaleProvider $locales,
        private readonly LayoutScopeResolverInterface $scopes,
        private readonly SectionCatalogProviderInterface $catalogs,
    ) {
    }

    /**
     * @param string|null $channel the first one when null
     *
     * @throws RequestException
     */
    public function get(?string $channel): EditedTheme
    {
        $edited = $this->channels->get((string) $channel) ?? throw RequestException::unknown('channel', (string) $channel, array_keys($this->channels()));
        $scope = $this->scopes->forChannel($edited);

        return new EditedTheme($edited, $scope, $this->catalogs->forScope($scope), $this->locales->all($edited));
    }

    /** @return array<string, string> the name of each channel, by code */
    public function channels(): array
    {
        $names = [];
        foreach ($this->channels->all() as $channel) {
            $code = (string) $channel->getCode();
            $names[$code] = $channel->getName() ?? $code;
        }

        return $names;
    }
}
