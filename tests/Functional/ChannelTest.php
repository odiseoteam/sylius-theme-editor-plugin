<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\ChannelInterface;

final class ChannelTest extends ThemeEditorTestCase
{
    private const SECOND = 'SECOND';

    protected function setUp(): void
    {
        parent::setUp();

        $first = $this->entityManager()->getRepository(ChannelInterface::class)->findOneBy(['enabled' => true]);
        self::assertInstanceOf(ChannelInterface::class, $first);

        $locale = $first->getDefaultLocale();
        self::assertNotNull($locale);

        $second = new Channel();
        $second->setCode(self::SECOND);
        $second->setName('Second shop');
        $second->setHostname('second.test');
        $second->setEnabled(true);
        $second->setTaxCalculationStrategy($first->getTaxCalculationStrategy());
        $second->setBaseCurrency($first->getBaseCurrency());
        $second->setDefaultLocale($locale);
        $second->addLocale($locale);
        $this->entityManager()->persist($second);
        $this->entityManager()->flush();

        $this->signInAsAdmin();
    }

    public function testEachChannelHasItsOwnDraftAndLayout(): void
    {
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('First shop')]);
        $this->publish();

        $this->channel = self::SECOND;
        self::assertFalse($this->state('home')['hasDraft']);
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Only in the second')]);
        $this->publish();

        $this->shop();
        self::assertSelectorTextContains('body', 'First shop');
        self::assertSelectorTextNotContains('body', 'Only in the second');

        $this->client->request('GET', 'http://second.test/en_US/');
        self::assertSelectorTextContains('body', 'Only in the second');
        self::assertSelectorTextNotContains('body', 'First shop');
    }

    public function testThePreviewShowsTheChosenChannelFromAnyHost(): void
    {
        $this->channel = self::SECOND;
        $this->saveSections('home', self::HOME, [...$this->homeSections(), $this->hero('Only in the second')]);

        $this->preview('home');

        self::assertSame('localhost', $this->client->getRequest()->getHost());
        self::assertSelectorTextContains('body', 'Only in the second');
        self::assertSame('//second.test/en_US/', $this->state('home')['storeUrl']);
    }

    public function testAChannelWithNothingToPreviewSaysSo(): void
    {
        $this->client->request('GET', '/admin/theme-editor/product/state?channel=' . self::SECOND);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAProductOfAnotherChannelIsNotPreviewed(): void
    {
        /** @var array{code: string} $product */
        $product = $this->state('product')['previewResource'];

        $this->client->request('GET', sprintf('/admin/theme-editor/product/state?channel=%s&resource=%s', self::SECOND, $product['code']));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnUnknownChannelIsNotReplacedByAnother(): void
    {
        $this->client->request('GET', '/admin/theme-editor/home?channel=GONE');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheEditorKnowsTheChannelsItCanEdit(): void
    {
        $this->channel = self::SECOND;
        $config = $this->editorConfig('home');

        self::assertSame(self::SECOND, $config['channel']);
        self::assertIsArray($config['channels']);
        self::assertContains('Second shop', array_column($config['channels'], 'name'));
        self::assertCount(2, $config['channels']);
        self::assertIsString($config['state']);
        self::assertStringContainsString('channel=' . self::SECOND, $config['state']);
    }
}
