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

final class AssistantRunTest extends KernelTestCase
{
    private const RED = ['settings' => ['primary' => '#ff0000']];

    private const BLUE = ['settings' => ['primary' => '#0000ff']];

    private const GREEN = ['settings' => ['primary' => '#00ff00']];

    private const HOME = ['order' => ['b', 'a']];

    private const CART = ['order' => ['d', 'c']];

    private DoctrineLayoutHistory $history;

    private DoctrineLayoutStorage $storage;

    private LayoutScope $scope;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $connection->executeStatement('DELETE FROM odiseo_theme_editor_layout');
        $connection->executeStatement('DELETE FROM odiseo_theme_editor_version');
        $this->history = new DoctrineLayoutHistory($connection);
        $this->storage = new DoctrineLayoutStorage($connection, $this->history);
        $this->scope = new LayoutScope('channel:WEB');
    }

    public function testThereIsNoneUntilAnAssistantChangesSomething(): void
    {
        $this->person(['@theme' => self::RED]);

        self::assertNull($this->storage->assistantRun($this->scope));
    }

    public function testUndoingBringsBackTheDraftThereWas(): void
    {
        $this->person(['@theme' => self::RED, 'home' => self::HOME]);
        $this->storage->publish($this->scope, []);
        // A zone back to what the code says is an empty document in the draft.
        $this->person(['@theme' => self::BLUE, 'home' => []]);

        $this->assistant(['@theme' => self::GREEN, 'home' => self::HOME, 'cart' => self::CART]);
        $this->undo();

        self::assertEquals(['@theme' => self::BLUE], $this->storage->working($this->scope));
        self::assertTrue($this->storage->hasDraft($this->scope));
        self::assertNull($this->storage->assistantRun($this->scope));
        self::assertEquals(['@theme' => self::RED, 'home' => self::HOME], $this->storage->live($this->scope));
    }

    public function testUndoingWithoutAPreviousDraftLeavesNone(): void
    {
        $this->assistant(['@theme' => self::GREEN]);
        self::assertTrue($this->storage->hasDraft($this->scope));

        $this->undo();

        self::assertFalse($this->storage->hasDraft($this->scope));
        self::assertSame([], $this->storage->working($this->scope));
    }

    public function testUndoingWithoutARunIsRefused(): void
    {
        $this->person(['@theme' => self::RED]);

        try {
            $this->storage->undoAssistantRun($this->scope, 'any');
            self::fail('There is nothing to undo.');
        } catch (LayoutConflictException) {
        }

        self::assertEquals(['@theme' => self::RED], $this->storage->working($this->scope));
    }

    public function testChangesInARowAreUndoneTogether(): void
    {
        $this->person(['@theme' => self::RED]);

        $this->assistant(['@theme' => self::GREEN]);
        $this->assistant(['home' => self::HOME]);
        $this->assistant(['@theme' => self::BLUE]);
        $this->undo();

        self::assertEquals(['@theme' => self::RED], $this->storage->working($this->scope));
    }

    public function testAPersonEditingInBetweenStartsAnotherRun(): void
    {
        $this->person(['@theme' => self::RED]);
        $this->assistant(['@theme' => self::GREEN]);
        $this->person(['home' => self::HOME]);

        $this->assistant(['@theme' => self::BLUE]);
        $this->undo();

        self::assertEquals(['@theme' => self::GREEN, 'home' => self::HOME], $this->storage->working($this->scope));
    }

    public function testEditedSinceTellsAPersonEditedAfter(): void
    {
        $before = new \DateTimeImmutable('-1 minute');
        $this->assistant(['@theme' => self::GREEN]);

        $run = $this->storage->assistantRun($this->scope);
        self::assertNotNull($run);
        self::assertFalse($run->editedSince);
        self::assertGreaterThan($before, $run->changedAt);
        self::assertLessThan(new \DateTimeImmutable('+1 minute'), $run->changedAt);

        $this->person(['home' => self::HOME]);

        self::assertTrue($this->storage->assistantRun($this->scope)?->editedSince);
    }

    public function testAChangeThatLeavesTheDraftAsItWasIsNoRun(): void
    {
        $this->person(['@theme' => self::RED]);

        $this->assistant(['@theme' => self::RED]);
        self::assertNull($this->storage->assistantRun($this->scope));

        $this->assistant(['@theme' => self::GREEN]);
        $this->assistant(['@theme' => self::RED]);
        self::assertNull($this->storage->assistantRun($this->scope));
        self::assertEquals(['@theme' => self::RED], $this->storage->working($this->scope));
    }

    public function testSavingWhatThereIsKeepsTheRun(): void
    {
        $this->person(['@theme' => self::RED]);
        $this->assistant(['@theme' => self::GREEN]);
        $this->person(['home' => self::HOME]);

        $this->assistant(['@theme' => self::GREEN]);
        $this->assistant([]);
        $this->undo();

        self::assertEquals(['@theme' => self::RED], $this->storage->working($this->scope));
    }

    public function testPublishingDiscardingAndRestoringEndTheRun(): void
    {
        $this->assistant(['@theme' => self::GREEN]);
        $this->storage->publish($this->scope, []);
        self::assertNull($this->storage->assistantRun($this->scope));

        $this->assistant(['@theme' => self::BLUE]);
        $this->storage->discard($this->scope);
        self::assertNull($this->storage->assistantRun($this->scope));

        $this->assistant(['@theme' => self::BLUE]);
        $this->storage->restore($this->scope, ['home' => self::HOME], true);
        self::assertNull($this->storage->assistantRun($this->scope));
        self::assertEquals(['home' => self::HOME], $this->storage->working($this->scope));
    }

    /** Undoing takes away what was edited since, so whoever undoes has to have seen it. */
    public function testUndoingSomethingElseThanWhatWasSeenIsRefused(): void
    {
        $this->assistant(['@theme' => self::GREEN]);
        $seen = $this->storage->assistantRun($this->scope)->revision ?? '';
        $this->person(['home' => self::HOME]);
        self::assertNotSame($seen, $this->storage->assistantRun($this->scope)?->revision);

        try {
            $this->storage->undoAssistantRun($this->scope, $seen);
            self::fail('Somebody edited meanwhile.');
        } catch (LayoutConflictException) {
        }

        self::assertEquals(['@theme' => self::GREEN, 'home' => self::HOME], $this->storage->working($this->scope));
        self::assertNotNull($this->storage->assistantRun($this->scope));
    }

    public function testAZoneBackToWhatIsPublishedIsNoDraftOfTheRun(): void
    {
        $this->person(['@theme' => self::RED]);
        $this->storage->publish($this->scope, []);

        $this->assistant(['@theme' => self::GREEN, 'home' => self::HOME]);
        $this->assistant(['@theme' => self::RED]);

        self::assertFalse($this->storage->assistantRun($this->scope)?->editedSince);
        $this->undo();
        self::assertFalse($this->storage->hasDraft($this->scope));
    }

    public function testAConflictKeepsNothing(): void
    {
        $this->person(['@theme' => self::RED]);

        try {
            $this->storage->saveAssistantDraft($this->scope, ['@theme' => self::GREEN], ['@theme' => 'old']);
            self::fail('An old revision has to be a conflict.');
        } catch (LayoutConflictException $conflict) {
            self::assertSame(['@theme' => DocumentRevision::of(self::RED)], $conflict->revisions);
        }

        self::assertEquals(['@theme' => self::RED], $this->storage->working($this->scope));
        self::assertNull($this->storage->assistantRun($this->scope));
    }

    public function testTheBackupIsNeitherLiveNorWorking(): void
    {
        $this->person(['cart' => self::CART]);
        $this->assistant(['@theme' => self::GREEN]);

        self::assertSame([], $this->storage->live($this->scope));
        self::assertEqualsCanonicalizing(['@theme', 'cart'], array_keys($this->storage->working($this->scope)));

        $this->storage->publish($this->scope, []);

        self::assertEqualsCanonicalizing(['@theme', 'cart'], array_keys($this->storage->live($this->scope)));
        self::assertEqualsCanonicalizing(['@theme', 'cart'], $this->history->versions($this->scope)[0]->zones);
    }

    public function testTheRunOfAnotherChannelStays(): void
    {
        $other = new LayoutScope('channel:OTHER');
        $this->storage->saveAssistantDraft($other, ['@theme' => self::GREEN], []);
        $this->assistant(['@theme' => self::BLUE]);

        $this->undo();

        self::assertNotNull($this->storage->assistantRun($other));
        self::assertEquals(['@theme' => self::GREEN], $this->storage->working($other));
    }

    private function undo(): void
    {
        $this->storage->undoAssistantRun($this->scope, $this->storage->assistantRun($this->scope)->revision ?? '');
    }

    /** @param array<string, array<string, mixed>> $documents */
    private function person(array $documents): void
    {
        $this->storage->saveDraft($this->scope, $documents, $this->revisions());
    }

    /** @param array<string, array<string, mixed>> $documents */
    private function assistant(array $documents): void
    {
        $this->storage->saveAssistantDraft($this->scope, $documents, $this->revisions());
    }

    /** @return array<string, string> */
    private function revisions(): array
    {
        return array_map(DocumentRevision::of(...), $this->storage->working($this->scope));
    }
}
