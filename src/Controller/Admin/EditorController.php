<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller\Admin;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Content\MediaLibrary;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorChannelProvider;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorLocaleProvider;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorStateBuilder;
use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutConflictException;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewUrlGenerator;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/** @phpstan-import-type Page from SectionCatalog */
final class EditorController
{
    /** Keys under this prefix are the editor's own texts; they are sent to its script without the prefix. */
    private const UI_PREFIX = 'odiseo_theme_editor.ui.';

    private const UI_SOURCE_LOCALE = 'en';

    /** Icons of the editor chrome; sections and blocks add their own. */
    private const ICONS = [
        'tabler:arrow-left', 'tabler:layout-list', 'tabler:palette', 'tabler:chevron-right', 'tabler:chevron-down',
        'tabler:device-desktop', 'tabler:device-mobile', 'tabler:arrow-back-up', 'tabler:arrow-forward-up', 'tabler:dots',
        'tabler:circle-plus', 'tabler:eye', 'tabler:eye-off', 'tabler:trash', 'tabler:copy', 'tabler:grip-vertical',
        'tabler:x', 'tabler:search', 'tabler:section', 'tabler:square', 'tabler:external-link', 'tabler:keyboard',
        'tabler:pointer', 'tabler:rotate', 'tabler:file', 'tabler:pencil', 'tabler:clipboard', 'tabler:clipboard-plus',
        'tabler:bold', 'tabler:italic', 'tabler:underline', 'tabler:link', 'tabler:list', 'tabler:list-numbers', 'tabler:h-2',
        'tabler:database', 'tabler:language', 'tabler:upload', 'tabler:photo', 'tabler:home', 'tabler:tag', 'tabler:category', 'tabler:file-text',
        'tabler:chevron-left', 'tabler:check', 'tabler:clear-formatting', 'tabler:history',
    ];

    public function __construct(
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly EditorCsrf $csrf,
        private readonly EditorAuthor $author,
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly LayoutScopeResolverInterface $scopes,
        private readonly EditorChannelProvider $channels,
        private readonly EditorLocaleProvider $locales,
        private readonly EditorStateBuilder $stateBuilder,
        private readonly DraftNormalizer $draftNormalizer,
        private readonly LayoutStorageInterface $storage,
        private readonly PreviewUrlGenerator $previewUrlGenerator,
        private readonly MediaLibrary $mediaLibrary,
        private readonly TranslatorInterface&TranslatorBagInterface $translator,
    ) {
    }

    public function index(Request $request): RedirectResponse
    {
        $channel = $this->channel($request);
        $page = array_key_first($this->catalog($channel)->getPages()) ?? throw new NotFoundHttpException('No editable pages are configured.');

        return new RedirectResponse($this->url('edit', $channel, ['page' => $page]));
    }

    public function edit(Request $request, string $page): Response
    {
        $channel = $this->channel($request);
        $catalog = $this->catalog($channel);
        $this->page($catalog, $page);

        $config = [
            'csrf' => $this->csrf->token(),
            'page' => $page,
            'pages' => [],
            'channel' => $channel->getCode(),
            'channels' => [],
            'locales' => [],
            'mediaMaxSize' => $this->mediaLibrary->maxSize(),
            'translations' => $this->uiTranslations(),
            'login' => $this->urlGenerator->generate('sylius_admin_login'),
        ];
        foreach (['links', 'media', 'versions'] as $action) {
            $config[$action] = $this->url($action, $channel);
        }
        foreach (['state', 'revisions', 'draft', 'publish', 'discard', 'undo_assistant'] as $action) {
            $config[$action] = $this->url($action, $channel, ['page' => $page]);
        }
        foreach ($catalog->getPages() as $code => $definition) {
            $config['pages'][] = [
                'code' => $code,
                'label' => $this->translator->trans($definition['label']),
                'icon' => $definition['icon'],
                'url' => $this->url('edit', $channel, ['page' => $code]),
            ];
        }
        foreach ($this->locales->all($channel) as $code => $name) {
            $config['locales'][] = ['code' => $code, 'name' => $name];
        }
        $config['defaultLocale'] = $config['locales'][0]['code'] ?? null;
        foreach ($this->channels->all() as $other) {
            $config['channels'][] = [
                'code' => $other->getCode(),
                'name' => $other->getName() ?? $other->getCode(),
                'url' => $this->url('edit', $other, ['page' => $page]),
            ];
        }

        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/admin/editor.html.twig', [
            'editor_config' => $config,
            'icons' => array_values(array_unique([...self::ICONS, ...$catalog->getIcons()])),
        ]));
    }

    public function state(Request $request, string $page): JsonResponse
    {
        $channel = $this->channel($request);
        $definition = $this->page($this->catalog($channel), $page);
        $preview = $this->preview($request, $channel, $definition) ?? throw new NotFoundHttpException('There is nothing to preview for this page.');

        return new JsonResponse([
            'csrf' => $this->csrf->token(),
            'locale' => $this->locale($request, $channel),
            'page' => ['code' => $page, 'label' => $this->translator->trans($definition['label']), 'resource' => $definition['resource']],
        ] + $preview + $this->stateBuilder->build($this->scopes->forChannel($channel), $page, $this->locale($request, $channel)));
    }

    /** The part of the state that says whether the rest is still what the editor has. */
    public function revisions(Request $request, string $page): JsonResponse
    {
        $channel = $this->channel($request);
        $this->page($this->catalog($channel), $page);

        return new JsonResponse($this->stateBuilder->revisions($this->scopes->forChannel($channel), $page));
    }

    /** Saves the zones that were sent. Nothing is saved, and the answer is a 409, when someone changed one of them meanwhile. */
    public function saveDraft(Request $request, string $page): JsonResponse
    {
        $channel = $this->channel($request);
        $catalog = $this->catalog($channel);
        $definition = $this->page($catalog, $page);
        $this->csrf->check($request);

        $scope = $this->scopes->forChannel($channel);
        $draft = $this->draftNormalizer->normalize($catalog, $page, $this->payload($request), $this->storage->working($scope), array_keys($this->locales->all($channel)));

        try {
            $this->storage->saveDraft($scope, $draft->documents, $draft->revisions);
        } catch (LayoutConflictException $conflict) {
            return $this->conflict($conflict);
        }

        return new JsonResponse([
            'hasDraft' => $this->storage->hasDraft($scope),
            'assistant' => $this->stateBuilder->assistant($scope),
            'revisions' => (object) array_map(DocumentRevision::of(...), $draft->documents),
            // Signed again, so the preview never expires while someone is working.
            'preview' => array_intersect_key($this->preview($request, $channel, $definition) ?? [], ['previewUrl' => true, 'sectionPreviewUrl' => true]),
        ]);
    }

    /**
     * Publishes the whole theme draft of the channel, whichever page it was edited from. Nothing is
     * published, and the answer is a 409, when someone changed what this person has on screen.
     */
    public function publish(Request $request, string $page): JsonResponse
    {
        $channel = $this->channel($request);
        $this->page($this->catalog($channel), $page);
        $this->csrf->check($request);
        $payload = $this->payload($request)['revisions'] ?? null;
        $revisions = [];
        foreach (is_array($payload) ? $payload : [] as $zone => $revision) {
            $revisions[(string) $zone] = is_string($revision) ? $revision : '';
        }

        try {
            $this->storage->publish($this->scopes->forChannel($channel), $revisions, $this->author->name());
        } catch (LayoutConflictException $conflict) {
            return $this->conflict($conflict);
        }

        return new JsonResponse(['hasDraft' => false]);
    }

    public function discard(Request $request, string $page): JsonResponse
    {
        $channel = $this->channel($request);
        $this->page($this->catalog($channel), $page);
        $this->csrf->check($request);
        $this->storage->discard($this->scopes->forChannel($channel));

        return new JsonResponse(['hasDraft' => false]);
    }

    /** Brings back the draft there was before an assistant changed it. The answer is a 409 when somebody changed the draft since this person last saw it. */
    public function undoAssistant(Request $request, string $page): JsonResponse
    {
        $channel = $this->channel($request);
        $this->page($this->catalog($channel), $page);
        $this->csrf->check($request);
        $scope = $this->scopes->forChannel($channel);

        try {
            $this->storage->undoAssistantRun($scope, $request->getPayload()->getString('revision'));
        } catch (LayoutConflictException $conflict) {
            return $this->conflict($conflict);
        }

        return new JsonResponse(['hasDraft' => $this->storage->hasDraft($scope)]);
    }

    /** @return array<mixed> */
    private function payload(Request $request): array
    {
        try {
            return $request->toArray();
        } catch (JsonException $exception) {
            throw new BadRequestHttpException('The request must be a JSON object.', $exception);
        }
    }

    private function conflict(LayoutConflictException $conflict): JsonResponse
    {
        return new JsonResponse(['revisions' => $conflict->revisions], Response::HTTP_CONFLICT);
    }

    private function channel(Request $request): ChannelInterface
    {
        return $this->channels->get($request->query->getString('channel')) ?? throw new NotFoundHttpException('There is no such channel to edit.');
    }

    /** The language on screen; null when the channel has none. */
    private function locale(Request $request, ChannelInterface $channel): ?string
    {
        return $this->locales->pick($channel, $request->query->getString('locale'));
    }

    private function catalog(ChannelInterface $channel): SectionCatalog
    {
        return $this->catalogs->forScope($this->scopes->forChannel($channel));
    }

    /** @param array<string, string> $parameters */
    private function url(string $action, ChannelInterface $channel, array $parameters = []): string
    {
        return $this->urlGenerator->generate('odiseo_theme_editor_admin_' . $action, $parameters + ['channel' => $channel->getCode()]);
    }

    /**
     * @param Page $definition
     *
     * @return array<string, mixed>|null
     */
    private function preview(Request $request, ChannelInterface $channel, array $definition): ?array
    {
        $resource = $request->query->getString('resource');

        return $this->previewUrlGenerator->generate($channel, $definition, '' === $resource ? null : $resource, $this->locale($request, $channel));
    }

    /** @return array<string, string> the editor's texts in the current locale, by short key */
    private function uiTranslations(): array
    {
        $translations = [];
        foreach (array_keys($this->translator->getCatalogue(self::UI_SOURCE_LOCALE)->all('messages')) as $key) {
            if (str_starts_with($key, self::UI_PREFIX)) {
                $translations[substr($key, strlen(self::UI_PREFIX))] = $this->translator->trans($key);
            }
        }

        return $translations;
    }

    /** @return Page */
    private function page(SectionCatalog $catalog, string $code): array
    {
        return $catalog->getPage($code) ?? throw new NotFoundHttpException(sprintf('Page "%s" is not editable.', $code));
    }
}
