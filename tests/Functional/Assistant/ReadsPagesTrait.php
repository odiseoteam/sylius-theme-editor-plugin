<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeOptions;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeReader;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Model\LocaleInterface;

/**
 * Reads the theme as an assistant does, in a shop with two languages.
 *
 * @phpstan-import-type PageDraft from ThemeReader
 */
trait ReadsPagesTrait
{
    private function addSpanish(): void
    {
        $spanish = $this->entityManager()->getRepository(LocaleInterface::class)->findOneBy(['code' => 'es_ES']);
        $channel = $this->entityManager()->getRepository(ChannelInterface::class)->findOneBy(['code' => 'FASHION_WEB']);
        self::assertInstanceOf(LocaleInterface::class, $spanish);
        self::assertInstanceOf(ChannelInterface::class, $channel);
        $channel->addLocale($spanish);
        $this->entityManager()->flush();
    }

    private function reader(): ThemeReader
    {
        /** @var ThemeReader $reader */
        $reader = static::getContainer()->get('odiseo_theme_editor.assistant.theme_reader');

        return $reader;
    }

    private function options(): ThemeOptions
    {
        /** @var ThemeOptions $options */
        $options = static::getContainer()->get('odiseo_theme_editor.assistant.theme_options');

        return $options;
    }

    /**
     * @param PageDraft $page
     *
     * @return array<string, mixed>
     */
    private function node(array $page, string $key): array
    {
        $pending = array_merge(...array_column($page['groups'], 'sections'));
        while (null !== $node = array_shift($pending)) {
            if ($key === $node['key']) {
                return $node;
            }
            /** @var list<array<string, mixed>> $children */
            $children = $node['children'] ?? [];
            $pending = [...$pending, ...$children];
        }

        self::fail(sprintf('There is no "%s" in the page.', $key));
    }
}
