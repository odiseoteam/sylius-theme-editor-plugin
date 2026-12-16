<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout;

use Odiseo\SyliusThemeEditorPlugin\Layout\SectionOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SectionOrderTest extends TestCase
{
    /**
     * @param list<string> $code
     * @param list<string> $stored
     * @param list<string> $added
     * @param list<string> $expected
     */
    #[DataProvider('provideOrders')]
    public function testItMergesTheStoredOrderWithTheOneInCode(array $code, array $stored, array $added, array $expected): void
    {
        self::assertSame($expected, SectionOrder::merge($code, $stored, $added));
    }

    /** @return iterable<string, array{list<string>, list<string>, list<string>, list<string>}> */
    public static function provideOrders(): iterable
    {
        yield 'without a stored order the code decides' => [['a', 'b'], [], [], ['a', 'b']];
        yield 'a new code section goes after its neighbour' => [['a', 'b', 'new', 'c'], ['c', 'a', 'b'], [], ['c', 'a', 'b', 'new']];
        yield 'a new first section goes first' => [['new', 'a'], ['a'], [], ['new', 'a']];
        yield 'two new sections keep their order' => [['a', 'new1', 'new2', 'b'], ['b', 'a'], [], ['b', 'a', 'new1', 'new2']];
        yield 'a removed code section is forgotten' => [['a'], ['a', 'gone'], [], ['a']];
        yield 'added sections keep their place' => [['a', 'b'], ['a', 'x', 'b'], ['x'], ['a', 'x', 'b']];
        yield 'an added section without a place goes last' => [['a', 'b'], [], ['x'], ['a', 'b', 'x']];
        yield 'a repeated name counts once' => [['a', 'b'], ['b', 'b', 'a'], [], ['b', 'a']];
    }
}
