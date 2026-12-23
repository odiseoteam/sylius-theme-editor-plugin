<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Editor;

use Sylius\Component\Core\Model\ChannelInterface;

/** The languages the texts of a channel are written in. */
final class EditorLocaleProvider
{
    /** @return array<string, string> name by code: the default one first, the rest by name */
    public function all(ChannelInterface $channel): array
    {
        $default = $channel->getDefaultLocale();
        if (null === $default) {
            return [];
        }

        $locales = [];
        foreach ([$default, ...$channel->getLocales()->toArray()] as $locale) {
            $code = (string) $locale->getCode();
            $locales[$code] = $locale->getName() ?? $code;
        }
        $first = [(string) $default->getCode() => null];
        $others = array_diff_key($locales, $first);
        asort($others);

        return array_intersect_key($locales, $first) + $others;
    }

    /** The one asked for, or the default one when the channel does not have it. */
    public function pick(ChannelInterface $channel, string $code): ?string
    {
        $locales = $this->all($channel);

        return isset($locales[$code]) ? $code : array_key_first($locales);
    }
}
