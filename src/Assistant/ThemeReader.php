<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Assistant;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorStateBuilder;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewUrlGenerator;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The draft as an assistant reads it: a page says only what somebody set, because everything it
 * reads takes room from the rest of the conversation.
 *
 * @phpstan-import-type Field from SectionCatalog
 * @phpstan-import-type FieldOption from ThemeOptions
 *
 * @phpstan-type Missing array{key: string, field: string, text: mixed, languages: list<string>}
 * @phpstan-type Theme array{channel: string|null, channels: list<array{code: string, name: string}>, languages: array<string, string>, defaultLanguage: string|null, pages: list<array{code: string, label: string, shows?: string}>, settings: object, fields: list<FieldOption>, styles: list<array{code: string, label: string}>, hasDraft: bool, editorUrl: string}
 * @phpstan-type PageDraft array{channel: string|null, page: string, language: string|null, revision: string, hasDraft: bool, editorUrl: string, previewUrl?: string, groups: list<array{key: string, label: string, sections: list<array<string, mixed>>}>, missingTranslations: list<Missing>}
 */
final class ThemeReader
{
    private const TEXT_TYPES = ['text', 'textarea', 'richtext'];

    public function __construct(
        private readonly EditedThemeProvider $themes,
        private readonly EditorStateBuilder $stateBuilder,
        private readonly ThemeOptions $options,
        private readonly LayoutStorageInterface $storage,
        private readonly PreviewUrlGenerator $previewUrlGenerator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UrlHelper $urlHelper,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return Theme
     *
     * @throws RequestException
     */
    public function theme(?string $channel): array
    {
        $theme = $this->themes->get($channel);
        $catalog = $theme->catalog;
        $channels = $pages = $styles = [];
        foreach ($this->themes->channels() as $code => $name) {
            $channels[] = ['code' => $code, 'name' => $name];
        }
        foreach ($catalog->getPages() as $code => $page) {
            $pages[] = ['code' => $code, 'label' => $this->translator->trans($page['label'])] + (null === $page['resource'] ? [] : ['shows' => $page['resource']]);
        }
        foreach ($catalog->getThemePresets() as $code => $style) {
            $styles[] = ['code' => $code, 'label' => $this->translator->trans($style['label'])];
        }
        $settings = $this->storage->working($theme->scope)[LayoutStorageInterface::THEME_ZONE]['settings'] ?? [];

        return [
            'channel' => $theme->channel->getCode(),
            'channels' => $channels,
            'languages' => $theme->locales,
            'defaultLanguage' => $theme->defaultLocale(),
            'pages' => $pages,
            'settings' => (object) array_intersect_key(is_array($settings) ? $settings : [], $catalog->getThemeFields()),
            'fields' => $this->options->fields($this->themeFields($catalog)),
            'styles' => $styles,
            'hasDraft' => $this->storage->hasDraft($theme->scope),
            'editorUrl' => $this->editorUrl($theme, (string) array_key_first($catalog->getPages())),
        ];
    }

    /**
     * @param string|null $locale the language of the texts; the default one of the channel when null
     * @param string|null $resource the code of the product, category or page to preview it with
     *
     * @return PageDraft
     *
     * @throws RequestException
     */
    public function page(?string $channel, string $page, ?string $locale, ?string $resource): array
    {
        $theme = $this->themes->get($channel);
        $locale = $theme->locale($locale);
        $previewUrl = $this->previewUrl($theme, $page, $locale, $resource);
        $tree = $this->tree($theme, $page, $locale);
        $groups = [];
        foreach ($tree->groups as $hook => $group) {
            $groups[] = [
                'key' => $hook,
                'label' => $group['label'],
                'sections' => array_map(fn (ThemeNode $node): array => $this->describe($node, $locale), $group['nodes']),
            ];
        }

        return [
            'channel' => $theme->channel->getCode(),
            'page' => $page,
            'language' => $locale,
            'revision' => $tree->revision(),
            'hasDraft' => $this->storage->hasDraft($theme->scope),
            'editorUrl' => $this->editorUrl($theme, $page),
            ...(null === $previewUrl ? [] : ['previewUrl' => $previewUrl]),
            'groups' => $groups,
            'missingTranslations' => $this->missingTranslations($theme, $tree),
        ];
    }

    /** @throws RequestException */
    public function tree(EditedTheme $theme, string $page, ?string $locale): ThemeTree
    {
        $theme->page($page);

        return ThemeTree::fromState($this->stateBuilder->build($theme->scope, $page, $locale));
    }

    public function editorUrl(EditedTheme $theme, string $page): string
    {
        return $this->urlGenerator->generate('odiseo_theme_editor_admin_edit', ['page' => $page, 'channel' => $theme->channel->getCode()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** Null when there is nothing to preview, such as a shop without products. */
    private function previewUrl(EditedTheme $theme, string $page, ?string $locale, ?string $resource): ?string
    {
        $definition = $theme->page($page);
        $preview = $this->previewUrlGenerator->generate($theme->channel, $definition, $resource, $locale);
        if (null !== $resource && $resource !== ($preview['previewResource']['code'] ?? null)) {
            throw new RequestException(null === $definition['resource']
                ? sprintf('The page "%s" is not shown with a product, a category or a content page: leave the resource out.', $page)
                : sprintf('There is no %s "%s" to preview the page with in this channel and language.', $definition['resource'], $resource));
        }

        return null === $preview ? null : $this->urlHelper->getAbsoluteUrl($preview['previewUrl']);
    }

    /** @return array<string, mixed> */
    private function describe(ThemeNode $node, ?string $locale): array
    {
        $values = $node->shownIn($locale);

        return ['key' => $node->key] + (null === $node->type ? ['core' => true] : ['type' => $node->type]) + ['label' => $node->label] + array_filter([
            'name' => $node->name,
            'visible' => $node->visible ? null : false,
            'values' => $values,
            'bindings' => $node->bindings,
            // The types say the fields of the others.
            'fields' => null === $node->type ? $this->options->fields($node->fields) : [],
            'defaults' => array_filter(array_diff_key($node->defaults, $values), static fn (mixed $value): bool => null !== $value),
            'accepts' => $node->acceptsSections ? 'sections' : null,
            'children' => array_map(fn (ThemeNode $child): array => $this->describe($child, $locale), $node->children),
        ], static fn (mixed $value): bool => null !== $value && [] !== $value);
    }

    /**
     * The texts somebody wrote that other languages show as they are.
     *
     * @return list<Missing>
     */
    private function missingTranslations(EditedTheme $theme, ThemeTree $tree): array
    {
        $default = $theme->defaultLocale();
        $others = array_keys(array_diff_key($theme->locales, [(string) $default => true]));
        $missing = [];
        foreach ($tree->nodes() as $node) {
            foreach ($node->fields as $name => $field) {
                $text = $node->shownIn($default)[$name] ?? null;
                if (null === $text || isset($node->bindings[$name]) || !SectionCatalog::isTranslatable($field) || !in_array($field['type'], self::TEXT_TYPES, true)) {
                    continue;
                }
                $languages = array_values(array_filter($others, static fn (string $locale): bool => !isset($node->translations[$locale][$name])));
                if ([] !== $languages) {
                    $missing[] = ['key' => $node->key, 'field' => $name, 'text' => $text, 'languages' => $languages];
                }
            }
        }

        return $missing;
    }

    /** @return array<string, Field> the ones of the theme, each color with the name of its scheme */
    private function themeFields(SectionCatalog $catalog): array
    {
        $fields = $catalog->getThemeFields();
        foreach ($catalog->getColorSchemes() as $code => $scheme) {
            foreach (SectionCatalog::SCHEME_ROLES as $role) {
                $fields[SectionCatalog::schemeField($code, $role)] = [
                    'label' => sprintf('%s: %s', $this->translator->trans($scheme['label']), $this->translator->trans('odiseo_theme_editor.theme.' . $role)),
                    'type' => 'color',
                    'default' => $scheme['colors'][$role],
                ];
            }
        }

        return $fields;
    }
}
