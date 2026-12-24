<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Assistant\ChangeSet;
use Odiseo\SyliusThemeEditorPlugin\Assistant\InvalidChangesException;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeNode;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ThemeTree;
use Odiseo\SyliusThemeEditorPlugin\Assistant\ValueChecker;
use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

/** The page: a banner that accepts sections, the deals, and a hero with blocks. "spacer" is a section and a block. */
final class ChangeSetTest extends TestCase
{
    private const HOME = CatalogFactory::HOME;

    private const BANNER = self::HOME . '|banner';

    private const DEALS = self::HOME . '|latest_deals';

    private const HERO = self::HOME . '|hero_1';

    private const HEADING = self::HERO . '|heading_1';

    private const GROUP = self::HERO . '|group_1';

    private const TEXT = self::HERO . '|text_1';

    private const BOUND = self::HERO . '|bound_1';

    private const SPACER = self::HERO . '|spacer_1';

    private SectionCatalog $catalog;

    protected function setUp(): void
    {
        $this->catalog = CatalogFactory::create();
    }

    public function testAddingASectionWithItsBlocks(): void
    {
        [$tree, $added] = $this->apply([[
            'action' => 'add', 'type' => 'hero', 'after' => self::BANNER,
            'values' => ['height' => 'large'], 'name' => ' Winter sale ',
            'blocks' => [
                ['type' => 'heading', 'name' => 'Offer', 'values' => ['text' => 'New season']],
                ['type' => 'group', 'blocks' => [['type' => 'text', 'values' => ['text' => '<p>Hi</p>']]]],
            ],
        ]]);

        self::assertCount(1, $added);
        $hero = $this->node($tree, $added[0]);
        self::assertSame(['height' => 'large'], $hero->values);
        self::assertSame(['Winter sale', 'Offer', null], [$hero->name, $hero->children[0]->name, $hero->children[1]->name]);
        self::assertSame(['heading', 'group'], array_map(static fn (ThemeNode $node): ?string => $node->type, $hero->children));
        self::assertSame(['text' => '<p>Hi</p>'], $hero->children[1]->children[0]->values);
        self::assertSame([self::BANNER, $added[0], self::DEALS, self::HERO], $this->keys($tree));
        $keys = array_map(static fn (ThemeNode $node): string => $node->key, iterator_to_array($hero->all(), false));
        self::assertCount(4, array_unique($keys));
        foreach (array_slice($keys, 1) as $key) {
            self::assertStringStartsWith($hero->key . '|', $key);
        }
    }

    public function testWithoutAPlaceItGoesLast(): void
    {
        [$tree, $added] = $this->apply([['action' => 'add', 'type' => 'hero'], ['action' => 'add', 'type' => 'heading', 'parent' => self::HERO]]);

        self::assertSame($added[0], $this->keys($tree)[3]);
        self::assertSame([self::HEADING, self::GROUP, self::BOUND, self::SPACER, $added[1]], array_map(static fn (ThemeNode $node): string => $node->key, $this->node($tree, self::HERO)->children));
    }

    public function testASectionGoesInsideTheOnesThatAcceptThem(): void
    {
        [$tree, $added] = $this->apply([['action' => 'add', 'type' => 'note', 'parent' => self::BANNER, 'values' => ['text' => 'Hi']]]);

        self::assertSame(self::HOME . '.banner|' . explode('|', $added[0])[1], $added[0]);
        self::assertSame($added[0], $this->node($tree, self::BANNER)->children[0]->key);
    }

    public function testUpdating(): void
    {
        [$tree] = $this->apply([
            ['action' => 'update', 'key' => self::HERO, 'values' => ['height' => 'small', 'background' => null], 'visible' => false, 'name' => 'Promo'],
            ['action' => 'update', 'key' => self::DEALS, 'values' => ['limit' => 8]],
        ]);

        $hero = $this->node($tree, self::HERO);
        self::assertSame(['title' => 'Sale', 'height' => 'small'], $hero->values);
        self::assertFalse($hero->visible);
        self::assertSame('Promo', $hero->name);
        self::assertSame(['limit' => 8], $this->node($tree, self::DEALS)->values);
    }

    public function testWritingInAnotherLanguage(): void
    {
        [$tree] = $this->apply([['action' => 'update', 'key' => self::HEADING, 'values' => ['text' => 'Nueva temporada']]], 'es_ES');
        $heading = $this->node($tree, self::HEADING);

        self::assertSame(['text' => 'New season'], $heading->values);
        self::assertSame(['es_ES' => ['text' => 'Nueva temporada']], $heading->translations);

        [$tree] = $this->apply([['action' => 'update', 'key' => self::HEADING, 'values' => ['text' => null]]], 'es_ES', $tree);
        self::assertSame([], $this->node($tree, self::HEADING)->translations);
    }

    /** It happens when the default language of the channel changed: the shop shows the one of the language. */
    public function testTheDefaultLanguageIsWrittenWhereItIsShown(): void
    {
        $tree = $this->tree();
        $this->node($tree, self::HEADING)->translations = ['en_US' => ['text' => 'Own']];

        [$tree] = $this->apply([['action' => 'update', 'key' => self::HEADING, 'values' => ['text' => 'Changed']]], 'en_US', $tree);

        self::assertSame(['text' => 'New season'], $this->node($tree, self::HEADING)->values);
        self::assertSame(['en_US' => ['text' => 'Changed']], $this->node($tree, self::HEADING)->translations);
    }

    public function testMoving(): void
    {
        [$tree] = $this->apply([
            ['action' => 'move', 'key' => self::HERO, 'after' => self::BANNER],
            ['action' => 'move', 'key' => self::DEALS, 'before' => self::BANNER],
            ['action' => 'move', 'key' => self::HEADING, 'parent' => self::GROUP],
            ['action' => 'move', 'key' => self::TEXT, 'after' => self::GROUP],
        ]);

        self::assertSame([self::DEALS, self::BANNER, self::HERO], $this->keys($tree));
        self::assertSame([self::GROUP, self::TEXT, self::BOUND, self::SPACER], array_map(static fn (ThemeNode $node): string => $node->key, $this->node($tree, self::HERO)->children));
        self::assertSame([self::HEADING], array_map(static fn (ThemeNode $node): string => $node->key, $this->node($tree, self::GROUP)->children));
    }

    public function testABlockThatMovesToAnotherSectionGetsItsKey(): void
    {
        [$tree, $added] = $this->apply([['action' => 'add', 'type' => 'hero', 'blocks' => []]]);
        [$tree] = $this->apply([['action' => 'move', 'key' => self::GROUP, 'parent' => $added[0]]], tree: $tree);

        $hero = $this->node($tree, $added[0]);
        self::assertSame($added[0] . '|group_1', $hero->children[0]->key);
        self::assertSame($added[0] . '|text_1', $hero->children[0]->children[0]->key);
    }

    public function testRemoving(): void
    {
        [$tree] = $this->apply([['action' => 'remove', 'key' => self::HEADING]]);
        self::assertNull($tree->find(self::HEADING));

        [$tree] = $this->apply([['action' => 'remove', 'key' => self::HERO]]);
        self::assertSame([self::BANNER, self::DEALS], $this->keys($tree));
    }

    public function testRichTextSaysWhatWasTakenOut(): void
    {
        $changes = static fn (string $text): array => [['action' => 'update', 'key' => self::TEXT, 'values' => ['text' => $text]]];

        self::assertSame([], $this->apply($changes('Plain text'))[2]);
        self::assertSame([], $this->apply($changes('<p>Hi</p>'))[2]);
        self::assertSame(
            [['key' => self::TEXT, 'field' => 'text', 'stored' => '<p>Hi</p>']],
            $this->apply($changes('<p onclick="alert(1)">Hi</p><script>alert(1)</script>'))[2],
        );
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('provideInvalid')]
    public function testInvalid(array $change, string $message, ?string $field = null, string $locale = 'en_US'): void
    {
        try {
            $this->apply([$change], $locale);
            self::fail('The change has to be refused.');
        } catch (InvalidChangesException $exception) {
            self::assertSame([['change' => 0] + (null === $field ? [] : ['field' => $field]) + ['message' => $message]], $exception->errors);
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string, 2?: string|null, 3?: string}> */
    public static function provideInvalid(): iterable
    {
        yield 'no action' => [['key' => self::HERO], 'It needs an action: add, update, move, remove.'];
        yield 'unknown action' => [['action' => 'publish'], 'It needs an action: add, update, move, remove.'];
        yield 'unknown property' => [['action' => 'move', 'key' => self::HERO, 'position' => 1], 'It does not take "position". It takes: action, key, after, before, parent.'];
        yield 'unknown key' => [['action' => 'remove', 'key' => 'nope'], 'There is nothing with the key "nope" in this page.'];
        yield 'no key' => [['action' => 'remove'], 'It needs the key of a section or a block.'];
        yield 'nothing to update' => [['action' => 'update', 'key' => self::HERO], 'It needs something to change: values, visible, name.'];
        yield 'unknown field' => [['action' => 'update', 'key' => self::HEADING, 'values' => ['size' => 'big']], 'There is no such field. It has: text.', 'size'];
        yield 'invalid value' => [['action' => 'update', 'key' => self::HERO, 'values' => ['height' => 'huge']], '"huge" is not an option. Use one of: small, large.', 'height'];
        yield 'invalid values' => [['action' => 'update', 'key' => self::HERO, 'values' => 'large'], 'The values have to be an object, by field.'];
        yield 'invalid visible' => [['action' => 'update', 'key' => self::HERO, 'visible' => 'no'], 'It has to be true or false.', 'visible'];
        yield 'name too long' => [['action' => 'update', 'key' => self::HERO, 'name' => str_repeat('a', 65)], 'It has to be a text of 64 characters at most, or null.', 'name'];
        yield 'name too long in a new block' => [['action' => 'add', 'type' => 'hero', 'blocks' => [['type' => 'heading', 'name' => str_repeat('a', 65)]]], 'It has to be a text of 64 characters at most, or null.', 'blocks.0.name'];
        yield 'connected field' => [['action' => 'update', 'key' => self::BOUND, 'values' => ['text' => 'Hi']], 'It shows "product.name", from the page. Someone has to disconnect it in the editor first.', 'text'];
        yield 'design in another language' => [['action' => 'update', 'key' => self::HERO, 'values' => ['height' => 'large']], 'It is the same in every language. Change it in the default one, en_US.', 'height', 'es_ES'];
        yield 'hiding in another language' => [['action' => 'update', 'key' => self::HERO, 'visible' => false], 'It is the same in every language. Change it in the default one, en_US.', 'visible', 'es_ES'];
        yield 'naming in another language' => [['action' => 'update', 'key' => self::HERO, 'name' => 'Promo'], 'It is the same in every language. Change it in the default one, en_US.', 'name', 'es_ES'];
        yield 'moving in another language' => [['action' => 'move', 'key' => self::HERO, 'before' => self::BANNER], 'Everything is in the same place in every language. Do this in the default one, en_US.', null, 'es_ES'];
        yield 'removing in another language' => [['action' => 'remove', 'key' => self::HERO], 'Everything is in the same place in every language. Do this in the default one, en_US.', null, 'es_ES'];
        yield 'a block as a section' => [['action' => 'move', 'key' => self::SPACER, 'parent' => self::HOME], 'It is a block, and only sections go there.'];
        yield 'adding in another language' => [['action' => 'add', 'type' => 'hero'], 'Everything is in the same place in every language. Do this in the default one, en_US.', null, 'es_ES'];
        yield 'unknown type' => [['action' => 'add', 'type' => 'nope'], '"nope" cannot go there. It accepts: hero, products, spacer.'];
        yield 'a nested section at the top' => [['action' => 'add', 'type' => 'note'], '"note" cannot go there. It accepts: hero, products, spacer.'];
        yield 'a block that only goes in another' => [['action' => 'add', 'type' => 'item', 'parent' => self::HERO], '"item" cannot go there. It accepts: heading, text, group, accordion, spacer.'];
        yield 'where nothing goes' => [['action' => 'add', 'type' => 'heading', 'parent' => self::DEALS], 'Nothing can be added there.'];
        yield 'unknown place' => [['action' => 'add', 'type' => 'hero', 'after' => 'nope'], 'There is nothing with the key "nope" in this page.'];
        yield 'two places' => [['action' => 'add', 'type' => 'hero', 'after' => self::BANNER, 'parent' => self::HOME], 'Say one place only: "after", "before" or "parent".'];
        yield 'an error in a nested block' => [['action' => 'add', 'type' => 'hero', 'blocks' => [['type' => 'group', 'blocks' => [['type' => 'heading', 'values' => ['nope' => 1]]]]]], 'There is no such field. It has: text.', 'blocks.0.blocks.0.nope'];
        yield 'a nested block that does not go there' => [['action' => 'add', 'type' => 'hero', 'blocks' => [['type' => 'item']]], '"item" cannot go there. It accepts: heading, text, group, accordion, spacer.', 'blocks.0'];
        yield 'a block with a property it does not take' => [['action' => 'add', 'type' => 'hero', 'blocks' => [['type' => 'heading', 'text' => 'Hi']]], 'It does not take "text". It takes: type, values, blocks, name.', 'blocks.0'];
        yield 'removing a section of the shop' => [['action' => 'remove', 'key' => self::DEALS], 'It is part of the shop and cannot be removed. Hide it with "update" and "visible": false.'];
        yield 'moving without a place' => [['action' => 'move', 'key' => self::HERO], 'It needs a place: "after", "before" or "parent".'];
        yield 'moving into itself' => [['action' => 'move', 'key' => self::GROUP, 'parent' => self::GROUP], 'It cannot go inside itself.'];
        yield 'moving after itself' => [['action' => 'move', 'key' => self::GROUP, 'after' => self::GROUP], 'It cannot go inside itself.'];
        yield 'moving into what it contains' => [['action' => 'move', 'key' => self::GROUP, 'after' => self::TEXT], 'It cannot go inside itself.'];
        yield 'moving a section of the shop elsewhere' => [['action' => 'move', 'key' => self::DEALS, 'parent' => self::BANNER], 'It is part of the shop: it only moves among the sections next to it.'];
        yield 'moving where it does not go' => [['action' => 'move', 'key' => self::HEADING, 'parent' => self::HOME], '"heading" cannot go there. It accepts: hero, products, spacer.'];
        yield 'data of the page in the header' => [['action' => 'move', 'key' => self::HERO, 'parent' => CatalogFactory::HEADER], 'It shows data of this page, which the header and the footer do not have.'];
    }

    /** It would be left behind: nothing knows what it is. */
    public function testWhatHoldsContentOfAMissingPluginStaysInItsPlace(): void
    {
        $message = 'It holds content of a plugin that is not installed now, which would be lost. It can only move inside where it is.';
        foreach ([[self::HERO, CatalogFactory::HEADER, self::GROUP], [self::GROUP, null, self::GROUP]] as [$key, $parent, $held]) {
            [$tree, $added] = $this->apply([['action' => 'add', 'type' => 'hero', 'blocks' => []], ['action' => 'remove', 'key' => self::BOUND]]);

            try {
                $this->apply([['action' => 'move', 'key' => $key, 'parent' => $parent ?? $added[0]]], tree: $tree, held: [$held]);
                self::fail(sprintf('"%s" has to stay.', $key));
            } catch (InvalidChangesException $exception) {
                self::assertSame($message, $exception->errors[0]['message']);
            }
        }

        [$tree] = $this->apply([
            ['action' => 'move', 'key' => self::HERO, 'before' => self::BANNER],
            ['action' => 'move', 'key' => self::GROUP, 'before' => self::HEADING],
        ], held: [self::HERO, self::GROUP]);
        self::assertSame(self::HERO, $this->keys($tree)[0]);
    }

    public function testEveryErrorIsReported(): void
    {
        try {
            $this->apply([
                ['action' => 'update', 'key' => self::HERO, 'values' => ['height' => 'huge', 'background' => 'red']],
                ['action' => 'update', 'key' => self::HERO, 'visible' => true],
                ['action' => 'remove', 'key' => 'nope'],
            ]);
            self::fail('The changes have to be refused.');
        } catch (InvalidChangesException $exception) {
            self::assertSame([[0, 'height'], [0, 'background'], [2, null]], array_map(static fn (array $error): array => [$error['change'] ?? null, $error['field'] ?? null], $exception->errors));
        }
    }

    public function testTheOriginalTreeIsUntouched(): void
    {
        $tree = $this->tree();
        $before = $this->describe($tree);

        $this->apply([['action' => 'remove', 'key' => self::HEADING], ['action' => 'update', 'key' => self::DEALS, 'visible' => false]], tree: $tree);
        self::assertSame($before, $this->describe($tree));

        try {
            $this->apply([['action' => 'remove', 'key' => self::HEADING], ['action' => 'remove', 'key' => 'nope']], tree: $tree);
        } catch (InvalidChangesException) {
        }
        self::assertSame($before, $this->describe($tree));
    }

    public function testThereIsALimitOfChanges(): void
    {
        $this->expectException(InvalidChangesException::class);
        $this->expectExceptionMessage('50 changes at most');

        $this->apply(array_fill(0, 51, ['action' => 'update', 'key' => self::HERO, 'visible' => true]));
    }

    public function testAPlaceThatIsFullIsSaid(): void
    {
        [$tree] = $this->apply(array_fill(0, 47, ['action' => 'add', 'type' => 'hero']));
        self::assertCount(50, $this->keys($tree));

        $this->expectException(InvalidChangesException::class);
        $this->expectExceptionMessage('There is no room there: 50 at most.');
        $this->apply([['action' => 'add', 'type' => 'hero']], tree: $tree);
    }

    public function testBlocksNestOnlySoDeep(): void
    {
        $nested = ['type' => 'heading'];
        for ($depth = 0; $depth < SectionCatalog::MAX_BLOCK_DEPTH; ++$depth) {
            $nested = ['type' => 'group', 'blocks' => [$nested]];
        }

        $this->expectException(InvalidChangesException::class);
        $this->expectExceptionMessage('Blocks nest 4 levels at most.');
        $this->apply([['action' => 'add', 'type' => 'hero', 'blocks' => [$nested]]]);
    }

    /**
     * @param list<mixed> $changes
     * @param list<string> $held
     *
     * @return array{ThemeTree, list<string>, list<array{key: string, field: string, stored: mixed}>}
     */
    private function apply(array $changes, string $locale = 'en_US', ?ThemeTree $tree = null, array $held = []): array
    {
        $checker = new ValueChecker(new FieldCleaner(new RichTextSanitizer()), static fn (): bool => true);
        $changeSet = new ChangeSet($this->catalog, $checker, new Presets(new IdentityTranslator()), $tree ?? $this->tree(), self::HOME, $locale, 'en_US', $held);
        $changeSet->apply($changes);

        return [$changeSet->tree, $changeSet->added, $changeSet->sanitized];
    }

    private function tree(): ThemeTree
    {
        $core = fn (string $id, bool $accepts): ThemeNode => new ThemeNode(self::HOME . '|' . $id, $id, null, false, $id, null, true, $this->catalog->getFields(self::HOME, $id, null), [], childHook: self::HOME . '.' . $id, acceptsSections: $accepts);

        $group = $this->block('group_1', 'group');
        $group->children = [$this->block('text_1', 'text')];
        $hero = new ThemeNode(self::HERO, 'hero_1', 'hero', false, 'Hero', null, true, $this->catalog->getSectionType('hero')['fields'] ?? [], ['title' => 'Sale', 'background' => '#ffffff']);
        $hero->children = [$this->block('heading_1', 'heading', ['text' => 'New season']), $group, $this->block('bound_1', 'heading', [], ['text' => 'product.name']), $this->block('spacer_1', 'spacer', ['height' => 4])];

        return new ThemeTree([
            CatalogFactory::HEADER => ['label' => 'Header', 'nodes' => []],
            self::HOME => ['label' => 'Template', 'nodes' => [$core('banner', true), $core('latest_deals', false), $hero]],
        ], []);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $bindings
     */
    private function block(string $id, string $type, array $values = [], array $bindings = []): ThemeNode
    {
        return new ThemeNode(self::HERO . '|' . $id, $id, $type, true, $type, null, true, $this->catalog->getBlockType($type)['fields'] ?? [], $values, bindings: $bindings);
    }

    /** @phpstan-impure */
    private function describe(ThemeTree $tree): string
    {
        return json_encode($tree->zones(), \JSON_THROW_ON_ERROR);
    }

    private function node(ThemeTree $tree, string $key): ThemeNode
    {
        return $tree->find($key) ?? self::fail(sprintf('There is no "%s".', $key));
    }

    /** @return list<string> */
    private function keys(ThemeTree $tree): array
    {
        return array_map(static fn (ThemeNode $node): string => $node->key, $tree->groups[self::HOME]['nodes']);
    }
}
