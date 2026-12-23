<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Odiseo\SyliusThemeEditorPlugin\Layout\DoctrineLayoutHistory;
use Odiseo\SyliusThemeEditorPlugin\Layout\DoctrineLayoutStorage;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Two people writing at the same instant: the database stops one of them, who has to start over. */
final class DoctrineLayoutStorageRetryTest extends TestCase
{
    /** @param class-string<DeadlockException|UniqueConstraintViolationException> $failure */
    #[DataProvider('failures')]
    public function testItStartsOverWhenTheDatabaseStopsIt(string $failure): void
    {
        $attempts = 0;
        $storage = $this->storage($failure, 1, $attempts);

        $storage->publish(new LayoutScope('channel:WEB'), []);

        self::assertSame(2, $attempts);
    }

    public function testItGivesUpWhenItKeepsFailing(): void
    {
        $attempts = 0;
        $storage = $this->storage(DeadlockException::class, 99, $attempts);

        $this->expectException(DeadlockException::class);

        $storage->publish(new LayoutScope('channel:WEB'), []);
    }

    /** @return iterable<string, array{class-string}> */
    public static function failures(): iterable
    {
        yield 'deadlock' => [DeadlockException::class];
        yield 'both inserted the same zone' => [UniqueConstraintViolationException::class];
    }

    /** @param class-string<DeadlockException|UniqueConstraintViolationException> $failure */
    private function storage(string $failure, int $failures, int &$attempts): DoctrineLayoutStorage
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('transactional')->willReturnCallback(static function () use ($failure, $failures, &$attempts): void {
            if (++$attempts <= $failures) {
                throw new $failure(new class('stopped') extends AbstractException {
                }, null);
            }
        });

        return new DoctrineLayoutStorage($connection, new DoctrineLayoutHistory($connection));
    }
}
