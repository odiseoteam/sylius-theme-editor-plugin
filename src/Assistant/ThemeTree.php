<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;

/** The draft of a page: its header, its template and its footer. */
final class ThemeTree
{
    /**
     * @param array<string, array{label: string, nodes: list<ThemeNode>}> $groups by the hook each one is
     * @param array<string, string> $revisions by zone
     */
    public function __construct(
        public array $groups,
        public readonly array $revisions,
    ) {
    }

    /** @param array<string, mixed> $built what EditorStateBuilder builds */
    public static function fromState(array $built): self
    {
        /** @var array{groups: list<array{label: string, hook: string, nodes: list<array<string, mixed>>}>, revisions: array<string, string>} $state */
        $state = $built;
        $groups = [];
        foreach ($state['groups'] as $group) {
            $groups[$group['hook']] = ['label' => $group['label'], 'nodes' => array_map(ThemeNode::fromState(...), $group['nodes'])];
        }

        return new self($groups, array_diff_key($state['revisions'], [LayoutStorageInterface::THEME_ZONE => true]));
    }

    public function __clone()
    {
        foreach ($this->groups as $hook => $group) {
            $this->groups[$hook]['nodes'] = array_map(static fn (ThemeNode $node): ThemeNode => clone $node, $group['nodes']);
        }
    }

    /** Identifies what the page says now, all its zones together. */
    public function revision(): string
    {
        $revisions = $this->revisions;
        ksort($revisions);

        return hash('xxh128', json_encode($revisions, \JSON_THROW_ON_ERROR));
    }

    /** @return iterable<ThemeNode> every section and block */
    public function nodes(): iterable
    {
        foreach ($this->groups as $group) {
            foreach ($group['nodes'] as $node) {
                yield from $node->all();
            }
        }
    }
}
