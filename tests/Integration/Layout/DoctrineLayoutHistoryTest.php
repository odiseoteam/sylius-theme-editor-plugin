<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Layout;

use Doctrine\DBAL\Connection;
use Odiseo\SyliusThemeEditorPlugin\Layout\DoctrineLayoutHistory;
use Odiseo\SyliusThemeEditorPlugin\Layout\DoctrineLayoutStorage;
use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutConflictException;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineLayoutHistoryTest extends KernelTestCase
{
    private const RED = ['settings' => ['primary' => '#ff0000']];

    private const BLUE = ['settings' => ['primary' => '#0000ff']];

    private const HOME = ['order' => ['b', 'a']];

    private Connection $connection;

    private DoctrineLayoutHistory $history;

    private DoctrineLayoutStorage $storage;

    private LayoutScope $scope;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->connection->executeStatement('DELETE FROM odiseo_theme_editor_layout');
        $this->connection->executeStatement('DELETE FROM odiseo_theme_editor_version');
        $this->history = new DoctrineLayoutHistory($connection);
        $this->storage = new DoctrineLayoutStorage($connection, $this->history);
        $this->scope = new LayoutScope('channel:WEB');
    }

    public function testPublishingKeepsWhatWasPublished(): void
    {
        $before = new \DateTimeImmutable('-1 minute');
        $this->publish(['@theme' => self::RED], 'Jane Doe');

        $version = $this->history->versions($this->scope)[0];

        self::assertSame('Jane Doe', $version->author);
        self::assertSame(['@theme'], $version->zones);
        self::assertGreaterThan($before, $version->publishedAt);
        self::assertLessThan(new \DateTimeImmutable('+1 minute'), $version->publishedAt);
        self::assertEquals(['@theme' => self::RED], $this->history->documents($this->scope, $version->id));
    }

    public function testTheFirstOneAlsoKeepsWhatWasThereBefore(): void
    {
        $this->connection->insert('odiseo_theme_editor_layout', [
            'scope' => $this->scope->key,
            'zone' => '@theme',
            'stage' => 'live',
            'document' => json_encode(self::RED, \JSON_THROW_ON_ERROR),
        ]);

        $this->publish(['@theme' => self::BLUE]);

        $versions = $this->history->versions($this->scope);
        self::assertCount(2, $versions);
        self::assertNull($versions[1]->publishedAt);
        self::assertNull($versions[1]->author);
        self::assertSame([], $versions[1]->zones);
        self::assertEquals(['@theme' => self::RED], $this->history->documents($this->scope, $versions[1]->id));
        self::assertEquals(['@theme' => self::BLUE], $this->history->documents($this->scope, $versions[0]->id));
    }

    public function testAVersionHoldsEveryZone(): void
    {
        $this->publish(['home' => self::HOME]);
        $this->publish(['@theme' => self::RED]);

        $versions = $this->history->versions($this->scope);

        self::assertCount(3, $versions);
        self::assertSame(['@theme'], $versions[0]->zones);
        self::assertEquals(['home' => self::HOME, '@theme' => self::RED], $this->history->documents($this->scope, $versions[0]->id));
    }

    public function testPublishingNothingAddsNone(): void
    {
        $this->storage->publish($this->scope, []);

        self::assertSame([], $this->history->versions($this->scope));
    }

    public function testAConflictAddsNone(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);

        try {
            $this->storage->publish($this->scope, ['@theme' => 'old']);
            self::fail('Publishing should conflict.');
        } catch (LayoutConflictException) {
        }

        self::assertSame([], $this->history->versions($this->scope));
    }

    public function testOnlyTheLastFiftyAndTheStartingPointAreKept(): void
    {
        $other = new LayoutScope('channel:MOBILE');
        $this->storage->saveDraft($other, ['@theme' => self::RED], []);
        $this->storage->publish($other, []);

        for ($width = 1; $width <= 52; ++$width) {
            $this->publish(['@theme' => ['settings' => ['width' => $width]]]);
        }

        $versions = $this->history->versions($this->scope);
        self::assertCount(51, $versions);
        self::assertEquals(['@theme' => ['settings' => ['width' => 52]]], $this->history->documents($this->scope, $versions[0]->id));
        self::assertEquals(['@theme' => ['settings' => ['width' => 3]]], $this->history->documents($this->scope, $versions[49]->id));
        self::assertNull($versions[50]->publishedAt);
        self::assertSame([], $this->history->documents($this->scope, $versions[50]->id));
        self::assertCount(2, $this->history->versions($other));
    }

    public function testAnotherScopeDoesNotSeeThem(): void
    {
        $this->publish(['@theme' => self::RED]);
        $other = new LayoutScope('channel:MOBILE');

        self::assertSame([], $this->history->versions($other));
        self::assertNull($this->history->documents($other, $this->history->versions($this->scope)[0]->id));
    }

    /** @param array<string, array<string, mixed>> $documents */
    private function publish(array $documents, ?string $author = null): void
    {
        $this->storage->saveDraft($this->scope, $documents, array_map(DocumentRevision::of(...), $this->storage->working($this->scope)));
        $this->storage->publish($this->scope, [], $author);
    }
}
