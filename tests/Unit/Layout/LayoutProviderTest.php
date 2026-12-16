<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutProvider;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;
use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewToken;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\RequestStack;

final class LayoutProviderTest extends TestCase
{
    public function testItReadsTheLiveLayoutOncePerRequest(): void
    {
        $storage = new InMemoryLayoutStorage(['home' => ['order' => ['b', 'a']], '@theme' => ['settings' => ['radius' => 8]]]);
        $provider = $this->provider($storage);

        self::assertSame(['b', 'a'], $provider->getZone('home')?->order);
        self::assertNull($provider->getZone('cart'));
        self::assertSame(['radius' => 8], $provider->getThemeSettings());
        self::assertSame(1, $storage->liveReads);

        $provider->reset();
        $provider->getZone('home');
        self::assertSame(2, $storage->liveReads);
    }

    public function testAStorageErrorIsLoggedAndGivesNoLayout(): void
    {
        // The new code is running and the migration is not done yet.
        $storage = $this->createStub(LayoutStorageInterface::class);
        $storage->method('live')->willThrowException(new \RuntimeException('Table not found'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $provider = $this->provider($storage, $logger);

        self::assertNull($provider->getZone('home'));
        self::assertSame([], $provider->getThemeSettings());
    }

    public function testWithoutAChannelThereIsNoLayout(): void
    {
        $storage = new InMemoryLayoutStorage(['home' => ['order' => ['b', 'a']]]);

        self::assertNull($this->provider($storage, scope: null)->getZone('home'));
        self::assertSame(0, $storage->liveReads);
    }

    public function testATransientZoneLastsForTheRequest(): void
    {
        $provider = $this->provider(new InMemoryLayoutStorage());
        $provider->addTransient('thumbnail', new ZoneLayout(['hero']));

        self::assertSame(['hero'], $provider->getZone('thumbnail')?->order);

        $provider->reset();
        self::assertNull($provider->getZone('thumbnail'));
    }

    private function provider(LayoutStorageInterface $storage, ?LoggerInterface $logger = null, ?LayoutScope $scope = new LayoutScope('channel:WEB')): LayoutProvider
    {
        $scopes = $this->createStub(LayoutScopeResolverInterface::class);
        $scopes->method('current')->willReturn($scope);

        return new LayoutProvider($storage, $scopes, new PreviewContext(new RequestStack(), new PreviewToken('secret')), $logger ?? new NullLogger());
    }
}
