<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Content\LinkCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\FieldCleaner;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use Odiseo\SyliusThemeEditorPlugin\Editor\UnavailableContent;
use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutConflictException;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Layout\ZoneLayout;

/**
 * Changes the draft for an assistant. What the shop shows only changes when a person publishes.
 *
 * @phpstan-import-type PageDraft from ThemeReader
 */
final class ThemeWriter
{
    private readonly ValueChecker $checker;

    public function __construct(
        private readonly EditedThemeProvider $themes,
        private readonly ThemeReader $reader,
        private readonly DraftNormalizer $normalizer,
        private readonly LayoutStorageInterface $storage,
        private readonly Presets $presets,
        private readonly UnavailableContent $unavailable,
        FieldCleaner $cleaner,
        LinkCatalog $links,
    ) {
        $this->checker = new ValueChecker($cleaner, static fn (string $reference): bool => null !== $links->find($reference));
    }

    /**
     * @param string $revision the one of the page when it was read
     * @param array<mixed> $changes as ChangeSet takes them
     * @param string|null $locale the language of the texts; the default one of the channel when null
     *
     * @return array{added: list<string>, sanitized: list<array{key: string, field: string, stored: mixed}>, page: PageDraft}
     *
     * @throws RequestException
     */
    public function changePage(?string $channel, string $page, string $revision, array $changes, ?string $locale): array
    {
        $theme = $this->themes->get($channel);
        $locale = $theme->locale($locale);
        $tree = $this->reader->tree($theme, $page, $locale);
        if ($revision !== $tree->revision()) {
            throw $this->conflict();
        }

        $changeSet = new ChangeSet($theme->catalog, $this->checker, $this->presets, $tree, $theme->page($page)['hook'], $locale, $theme->defaultLocale(), $this->held($theme, $tree));
        $changeSet->apply($changes);

        $before = $tree->zones();
        $zones = [];
        foreach ($changeSet->tree->zones() as $hook => $sections) {
            if ($sections !== ($before[$hook] ?? [])) {
                $zones[$hook] = ['revision' => $tree->revisions[$hook] ?? '', 'sections' => $sections];
            }
        }
        $this->save($theme, $page, ['zones' => $zones]);

        return ['added' => $changeSet->added, 'sanitized' => $changeSet->sanitized, 'page' => $this->reader->page($channel, $page, $locale, null)];
    }

    /**
     * @param array<mixed> $values by setting; null goes back to the one of the shop
     * @param string|null $style a one-click style, applied before the values
     *
     * @return array{settings: object, hasDraft: bool, editorUrl: string}
     *
     * @throws RequestException
     */
    public function changeSettings(?string $channel, array $values, ?string $style): array
    {
        $theme = $this->themes->get($channel);
        $document = $this->storage->working($theme->scope)[LayoutStorageInterface::THEME_ZONE] ?? [];
        $settings = is_array($document['settings'] ?? null) ? $document['settings'] : [];
        if (null !== $style) {
            $styles = $theme->catalog->getThemePresets();
            $settings = ($styles[$style] ?? throw RequestException::unknown('style', $style, array_keys($styles)))['values'] + array_diff_key($settings, $this->styledFields($theme->catalog));
        }

        $fields = $theme->catalog->getThemeFields();
        $errors = [];
        foreach ($values as $name => $value) {
            try {
                $settings[$name] = $this->checker->check($fields[$name] ?? throw new RequestException('There is no such setting.'), $value);
            } catch (RequestException $exception) {
                $errors[] = ['field' => (string) $name, 'message' => $exception->getMessage()];
            }
        }
        if ([] !== $errors) {
            throw new InvalidChangesException($errors);
        }

        $this->save($theme, (string) array_key_first($theme->catalog->getPages()), ['theme' => ['revision' => DocumentRevision::of($document), 'values' => $settings]]);

        return array_intersect_key($this->reader->theme($channel), ['settings' => true, 'hasDraft' => true, 'editorUrl' => true]);
    }

    /** @param array<string, mixed> $payload as the editor sends it */
    private function save(EditedTheme $theme, string $page, array $payload): void
    {
        $draft = $this->normalizer->normalize($theme->catalog, $page, $payload, $this->storage->working($theme->scope), array_keys($theme->locales));

        try {
            $this->storage->saveAssistantDraft($theme->scope, $draft->documents, $draft->revisions);
        } catch (LayoutConflictException) {
            throw $this->conflict();
        }
    }

    /** @return list<string> */
    private function held(EditedTheme $theme, ThemeTree $tree): array
    {
        $held = [];
        foreach (array_intersect_key($this->storage->working($theme->scope), $tree->revisions) as $hook => $document) {
            $held = [...$held, ...$this->unavailable->holders(ZoneLayout::fromDocument($document), $theme->catalog, $hook)];
        }

        return $held;
    }

    private function conflict(): RequestException
    {
        return new RequestException('Nothing was saved: someone changed this since you read it. Please read it again and send the changes for what it says now.');
    }

    /** @return array<string, true> the settings a style sets: every color, and the groups that are not left out of styles */
    private function styledFields(SectionCatalog $catalog): array
    {
        $kept = [];
        foreach ($catalog->getThemeSettings() as $group) {
            if (!$group['styled']) {
                $kept += $group['fields'];
            }
        }

        return array_fill_keys(array_keys(array_diff_key($catalog->getThemeFields(), $kept)), true);
    }
}
