<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\CachedLayoutStorage;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CachedLayoutStorageTest extends TestCase
{
    public function testLiveIsReadOnceAndAgainAfterPublishing(): void
    {
        $inner = new InMemoryLayoutStorage(['home' => ['order' => ['a']]]);
        $storage = new CachedLayoutStorage($inner, new ArrayAdapter());
        $scope = new LayoutScope('channel:WEB');

        $storage->live($scope);
        self::assertSame(['home' => ['order' => ['a']]], $storage->live($scope));
        self::assertSame(1, $inner->liveReads);

        $storage->saveDraft($scope, ['home' => ['order' => ['b']]], []);
        self::assertSame(['home' => ['order' => ['a']]], $storage->live($scope));
        self::assertSame(1, $inner->liveReads);

        $storage->publish($scope, []);
        self::assertSame(['home' => ['order' => ['b']]], $storage->live($scope));
        self::assertSame(2, $inner->liveReads);
    }

    public function testEachScopeHasItsOwnEntry(): void
    {
        $inner = new InMemoryLayoutStorage();
        $storage = new CachedLayoutStorage($inner, new ArrayAdapter());

        $storage->live(new LayoutScope('channel:WEB'));
        $storage->live(new LayoutScope('channel:MOBILE'));

        self::assertSame(2, $inner->liveReads);
    }

    public function testTheWorkingLayoutIsNeverCached(): void
    {
        $inner = new InMemoryLayoutStorage();
        $storage = new CachedLayoutStorage($inner, new ArrayAdapter());
        $scope = new LayoutScope('channel:WEB');

        $storage->working($scope);
        $storage->working($scope);

        self::assertSame(2, $inner->workingReads);
    }
}
