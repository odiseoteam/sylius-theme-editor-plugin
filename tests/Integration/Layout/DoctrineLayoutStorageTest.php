<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Integration\Layout;

use Doctrine\DBAL\Connection;
use Odiseo\SyliusThemeEditorPlugin\Layout\DoctrineLayoutHistory;
use Odiseo\SyliusThemeEditorPlugin\Layout\DoctrineLayoutStorage;
use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\DraftExistsException;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutConflictException;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineLayoutStorageTest extends KernelTestCase
{
    private const RED = ['settings' => ['primary' => '#ff0000']];

    private const BLUE = ['settings' => ['primary' => '#0000ff']];

    private Connection $connection;

    private DoctrineLayoutStorage $storage;

    private LayoutScope $scope;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
        $this->connection->executeStatement('DELETE FROM odiseo_theme_editor_layout');
        $this->storage = new DoctrineLayoutStorage($connection, new DoctrineLayoutHistory($connection));
        $this->scope = new LayoutScope('channel:WEB');
    }

    public function testAChannelWithoutLayoutsIsEmpty(): void
    {
        self::assertSame([], $this->storage->live($this->scope));
        self::assertSame([], $this->storage->working($this->scope));
        self::assertFalse($this->storage->hasDraft($this->scope));
    }

    public function testADraftIsNotLiveUntilItIsPublished(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);

        self::assertSame([], $this->storage->live($this->scope));
        self::assertSame(['@theme' => self::RED], $this->storage->working($this->scope));
        self::assertTrue($this->storage->hasDraft($this->scope));

        $this->storage->publish($this->scope, []);

        self::assertSame(['@theme' => self::RED], $this->storage->live($this->scope));
        self::assertFalse($this->storage->hasDraft($this->scope));
    }

    public function testChannelsDoNotShareLayouts(): void
    {
        $other = new LayoutScope('channel:MOBILE');
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);
        $this->storage->saveDraft($other, ['@theme' => self::BLUE], []);

        $this->storage->publish($this->scope, []);

        self::assertSame(['@theme' => self::RED], $this->storage->live($this->scope));
        self::assertSame([], $this->storage->live($other));
        self::assertSame(['@theme' => self::BLUE], $this->storage->working($other));
    }

    public function testOnlyTheGivenZonesAreWritten(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);

        self::assertSame(1, $this->rows());
    }

    public function testEditingFromTheCurrentRevisionReplacesTheDraft(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], ['@theme' => '']);
        $this->storage->saveDraft($this->scope, ['@theme' => self::BLUE], ['@theme' => DocumentRevision::of(self::RED)]);

        self::assertSame(['@theme' => self::BLUE], $this->storage->working($this->scope));
        self::assertSame(1, $this->rows());
    }

    public function testSavingFromAnOldRevisionIsAConflictAndSavesNothing(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);

        try {
            $this->storage->saveDraft($this->scope, ['home' => ['order' => ['b', 'a']], '@theme' => self::BLUE], ['home' => '', '@theme' => '']);
            self::fail('The second save should conflict.');
        } catch (LayoutConflictException $conflict) {
            self::assertSame(['@theme' => DocumentRevision::of(self::RED)], $conflict->revisions);
        }

        self::assertSame(['@theme' => self::RED], $this->storage->working($this->scope));
    }

    public function testTwoPeopleOnDifferentZonesDoNotConflict(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], ['@theme' => '']);
        $this->storage->saveDraft($this->scope, ['home' => ['order' => ['b', 'a']]], ['home' => '']);

        self::assertEqualsCanonicalizing(['@theme', 'home'], array_keys($this->storage->working($this->scope)));
    }

    public function testSavingWhatIsAlreadyThereIsNotAConflict(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], ['@theme' => '']);
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], ['@theme' => '']);

        self::assertSame(1, $this->rows());
    }

    public function testADraftEqualToTheLiveDocumentIsDropped(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);
        $this->storage->publish($this->scope, []);
        $this->storage->saveDraft($this->scope, ['@theme' => self::BLUE], ['@theme' => DocumentRevision::of(self::RED)]);
        self::assertTrue($this->storage->hasDraft($this->scope));

        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], ['@theme' => DocumentRevision::of(self::BLUE)]);

        self::assertFalse($this->storage->hasDraft($this->scope));
    }

    public function testPublishingAnEmptyDocumentRestoresTheCodeLayout(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);
        $this->storage->publish($this->scope, []);
        $this->storage->saveDraft($this->scope, ['@theme' => []], ['@theme' => DocumentRevision::of(self::RED)]);

        self::assertTrue($this->storage->hasDraft($this->scope));
        self::assertSame([], $this->storage->working($this->scope));
        self::assertSame(['@theme' => self::RED], $this->storage->live($this->scope));

        $this->storage->publish($this->scope, []);

        self::assertSame(0, $this->rows());
    }

    public function testDiscardingKeepsWhatIsPublished(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);
        $this->storage->publish($this->scope, []);
        $this->storage->saveDraft($this->scope, ['@theme' => self::BLUE, 'home' => ['order' => ['b', 'a']]], ['@theme' => DocumentRevision::of(self::RED)]);

        $this->storage->discard($this->scope);

        self::assertSame(['@theme' => self::RED], $this->storage->working($this->scope));
        self::assertFalse($this->storage->hasDraft($this->scope));
    }

    public function testPublishingWhatSomeoneElseDiscardedIsAConflict(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);
        $this->storage->discard($this->scope);

        $this->assertPublishingConflicts(['@theme' => DocumentRevision::of(self::RED), 'home' => ''], ['@theme' => '']);
    }

    public function testPublishingWhatSomeoneElseChangedIsAConflictAndPublishesNothing(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED], []);

        $this->assertPublishingConflicts(['@theme' => ''], ['@theme' => DocumentRevision::of(self::RED)]);
        self::assertSame([], $this->storage->live($this->scope));
        self::assertTrue($this->storage->hasDraft($this->scope));
    }

    public function testPublishingWhatIsOnScreenAlsoPublishesTheOtherPages(): void
    {
        $this->storage->saveDraft($this->scope, ['@theme' => self::RED, 'home' => ['order' => ['b', 'a']]], []);

        $this->storage->publish($this->scope, ['@theme' => DocumentRevision::of(self::RED)]);

        self::assertEqualsCanonicalizing(['@theme', 'home'], array_keys($this->storage->live($this->scope)));
    }

    public function testRestoringLeavesItAsADraft(): void
    {
        $this->publish(['@theme' => self::BLUE]);

        $this->storage->restore($this->scope, ['@theme' => self::RED], false);

        self::assertSame(['@theme' => self::RED], $this->storage->working($this->scope));
        self::assertSame(['@theme' => self::BLUE], $this->storage->live($this->scope));
        self::assertTrue($this->storage->hasDraft($this->scope));
    }

    public function testRestoringRemovesWhatCameLater(): void
    {
        $this->publish(['@theme' => self::RED, 'home' => ['order' => ['b', 'a']]]);

        $this->storage->restore($this->scope, ['@theme' => self::RED], false);
        self::assertSame(['@theme' => self::RED], $this->storage->working($this->scope));

        $this->storage->publish($this->scope, []);
        self::assertSame(['@theme' => self::RED], $this->storage->live($this->scope));
    }

    public function testRestoringWhatIsPublishedLeavesNoDraft(): void
    {
        $this->publish(['@theme' => self::RED]);

        $this->storage->restore($this->scope, ['@theme' => self::RED], false);

        self::assertFalse($this->storage->hasDraft($this->scope));
    }

    public function testRestoringDoesNotReplaceADraftUnlessAskedTo(): void
    {
        $this->publish(['@theme' => self::BLUE]);
        $this->storage->saveDraft($this->scope, ['home' => ['order' => ['b', 'a']]], []);

        try {
            $this->storage->restore($this->scope, ['@theme' => self::RED], false);
            self::fail('There is a draft.');
        } catch (DraftExistsException) {
        }
        self::assertEquals(['@theme' => self::BLUE, 'home' => ['order' => ['b', 'a']]], $this->storage->working($this->scope));

        $this->storage->restore($this->scope, ['@theme' => self::RED], true);
        self::assertSame(['@theme' => self::RED], $this->storage->working($this->scope));
        self::assertSame(['@theme' => self::BLUE], $this->storage->live($this->scope));
    }

    /** @param array<string, array<string, mixed>> $documents */
    private function publish(array $documents): void
    {
        $this->storage->saveDraft($this->scope, $documents, []);
        $this->storage->publish($this->scope, []);
    }

    /**
     * @param array<string, string> $revisions
     * @param array<string, string> $expected
     */
    private function assertPublishingConflicts(array $revisions, array $expected): void
    {
        try {
            $this->storage->publish($this->scope, $revisions);
            self::fail('Publishing should conflict.');
        } catch (LayoutConflictException $conflict) {
            self::assertSame($expected, $conflict->revisions);
        }
    }

    private function rows(): int
    {
        /** @var int|string $count */
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM odiseo_theme_editor_layout');

        return (int) $count;
    }
}
