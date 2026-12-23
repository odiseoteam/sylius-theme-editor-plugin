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

    public function find(string $key): ?ThemeNode
    {
        foreach ($this->nodes() as $node) {
            if ($key === $node->key) {
                return $node;
            }
        }

        return null;
    }

    /** What a section or a block is in: the hook of its group, or another one. Null when it is not in the page. */
    public function parentOf(ThemeNode $node): ThemeNode|string|null
    {
        foreach ($this->groups as $hook => $group) {
            if (in_array($node, $group['nodes'], true)) {
                return $hook;
            }
        }
        foreach ($this->nodes() as $parent) {
            if (in_array($node, $parent->children, true)) {
                return $parent;
            }
        }

        return null;
    }

    /** @return list<ThemeNode> */
    public function childrenOf(ThemeNode|string $parent): array
    {
        return is_string($parent) ? $this->groups[$parent]['nodes'] : $parent->children;
    }

    /** @param list<ThemeNode> $children */
    public function setChildrenOf(ThemeNode|string $parent, array $children): void
    {
        if (is_string($parent)) {
            $this->groups[$parent]['nodes'] = $children;
        } else {
            $parent->children = $children;
        }
    }

    /** @return array<string, list<array<string, mixed>>> every section of each zone, in the format DraftNormalizer takes */
    public function zones(): array
    {
        $zones = [];
        foreach ($this->groups as $hook => $group) {
            $zones[$hook] = array_map(static fn (ThemeNode $node): array => $node->toDraft(), $group['nodes']);
        }
        foreach ($this->nodes() as $node) {
            if (null !== $node->childHook) {
                $zones[$node->childHook] = array_map(static fn (ThemeNode $child): array => $child->toDraft(), $node->children);
            }
        }

        return $zones;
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
