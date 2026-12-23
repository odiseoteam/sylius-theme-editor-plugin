<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Editor\EditorLocaleProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Locale\Model\Locale;

final class EditorLocaleProviderTest extends TestCase
{
    private EditorLocaleProvider $locales;

    protected function setUp(): void
    {
        \Locale::setDefault('en');
        $this->locales = new EditorLocaleProvider();
    }

    public function testTheDefaultLanguageGoesFirstAndTheRestByName(): void
    {
        $channel = $this->channel('es_ES', ['fr_FR', 'es_ES', 'en_US']);

        self::assertSame(
            ['es_ES' => 'Spanish (Spain)', 'en_US' => 'English (United States)', 'fr_FR' => 'French (France)'],
            $this->locales->all($channel),
        );
    }

    public function testTheDefaultLanguageIsOneOfThemEvenIfTheChannelDoesNotListIt(): void
    {
        self::assertSame(['es_ES', 'en_US'], array_keys($this->locales->all($this->channel('es_ES', ['en_US']))));
    }

    public function testAChannelWithoutADefaultLanguageHasNone(): void
    {
        $channel = $this->channel(null, ['en_US']);

        self::assertSame([], $this->locales->all($channel));
        self::assertNull($this->locales->pick($channel, 'en_US'));
    }

    public function testItPicksTheAskedLanguageOrTheDefaultOne(): void
    {
        $channel = $this->channel('en_US', ['en_US', 'es_ES']);

        self::assertSame('es_ES', $this->locales->pick($channel, 'es_ES'));
        self::assertSame('en_US', $this->locales->pick($channel, 'xx_XX'));
        self::assertSame('en_US', $this->locales->pick($channel, ''));
    }

    /** @param list<string> $codes */
    private function channel(?string $default, array $codes): Channel
    {
        $channel = new Channel();
        $channel->setDefaultLocale(null === $default ? null : $this->locale($default));
        foreach ($codes as $code) {
            $channel->addLocale($this->locale($code));
        }

        return $channel;
    }

    private function locale(string $code): Locale
    {
        $locale = new Locale();
        $locale->setCode($code);

        return $locale;
    }
}
