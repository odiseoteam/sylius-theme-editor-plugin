<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller\Admin;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalogProviderInterface;
use Odiseo\SyliusThemeEditorPlugin\Content\ShopContext;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorStateBuilder;
use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutConflictException;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewUrlGenerator;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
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
        'tabler:database', 'tabler:upload', 'tabler:photo', 'tabler:home', 'tabler:tag', 'tabler:category', 'tabler:file-text',
        'tabler:chevron-left', 'tabler:check', 'tabler:clear-formatting',
    ];

    public function __construct(
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly EditorCsrf $csrf,
        private readonly SectionCatalogProviderInterface $catalogs,
        private readonly LayoutScopeResolverInterface $scopes,
        private readonly ShopContext $shopContext,
        private readonly EditorStateBuilder $stateBuilder,
        private readonly DraftNormalizer $draftNormalizer,
        private readonly LayoutStorageInterface $storage,
        private readonly PreviewUrlGenerator $previewUrlGenerator,
        private readonly TranslatorInterface&TranslatorBagInterface $translator,
    ) {
    }

    public function index(): RedirectResponse
    {
        $page = array_key_first($this->catalog()->getPages()) ?? throw new NotFoundHttpException('No editable pages are configured.');

        return new RedirectResponse($this->urlGenerator->generate('odiseo_theme_editor_admin_edit', ['page' => $page]));
    }

    public function edit(string $page): Response
    {
        $this->page($page);

        $config = ['csrf' => $this->csrf->token(), 'page' => $page, 'pages' => [], 'translations' => $this->uiTranslations()];
        $config['login'] = $this->urlGenerator->generate('sylius_admin_login');
        foreach (['links', 'media'] as $action) {
            $config[$action] = $this->urlGenerator->generate('odiseo_theme_editor_admin_' . $action);
        }
        foreach (['state', 'draft', 'publish', 'discard'] as $action) {
            $config[$action] = $this->urlGenerator->generate('odiseo_theme_editor_admin_' . $action, ['page' => $page]);
        }
        foreach ($this->catalog()->getPages() as $code => $definition) {
            $config['pages'][] = [
                'code' => $code,
                'label' => $this->translator->trans($definition['label']),
                'icon' => $definition['icon'],
                'url' => $this->urlGenerator->generate('odiseo_theme_editor_admin_edit', ['page' => $code]),
            ];
        }

        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/admin/editor.html.twig', [
            'editor_config' => $config,
            'icons' => array_values(array_unique([...self::ICONS, ...$this->catalog()->getIcons()])),
        ]));
    }

    public function state(Request $request, string $page): JsonResponse
    {
        $definition = $this->page($page);
        $resource = $request->query->getString('resource');
        $preview = $this->previewUrlGenerator->generate($definition, '' === $resource ? null : $resource)
            ?? throw new NotFoundHttpException('There is nothing to preview for this page.');

        return new JsonResponse(['csrf' => $this->csrf->token(), 'page' => ['code' => $page, 'label' => $this->translator->trans($definition['label']), 'resource' => $definition['resource']]] + $preview + $this->stateBuilder->build($this->scope(), $page));
    }

    /** Saves the zones that were sent. Nothing is saved, and the answer is a 409, when someone changed one of them meanwhile. */
    public function saveDraft(Request $request, string $page): JsonResponse
    {
        $this->page($page);
        $this->csrf->check($request);

        try {
            $payload = $request->toArray();
        } catch (JsonException $exception) {
            throw new BadRequestHttpException('The draft must be a JSON object.', $exception);
        }

        $scope = $this->scope();
        $draft = $this->draftNormalizer->normalize($this->catalog(), $page, $payload);

        try {
            $this->storage->saveDraft($scope, $draft->documents, $draft->revisions);
        } catch (LayoutConflictException $conflict) {
            return new JsonResponse(['revisions' => $conflict->revisions], Response::HTTP_CONFLICT);
        }

        return new JsonResponse([
            'hasDraft' => $this->storage->hasDraft($scope),
            'revisions' => (object) array_map(DocumentRevision::of(...), $draft->documents),
        ]);
    }

    /** Publishes the whole theme draft, whichever page it was edited from. */
    public function publish(Request $request, string $page): JsonResponse
    {
        $this->page($page);
        $this->csrf->check($request);
        $this->storage->publish($this->scope());

        return new JsonResponse(['hasDraft' => false]);
    }

    public function discard(Request $request, string $page): JsonResponse
    {
        $this->page($page);
        $this->csrf->check($request);
        $this->storage->discard($this->scope());

        return new JsonResponse(['hasDraft' => false]);
    }

    private function scope(): LayoutScope
    {
        $channel = $this->shopContext->getChannel() ?? throw new NotFoundHttpException('There is no enabled channel to edit.');

        return $this->scopes->forChannel($channel);
    }

    private function catalog(): SectionCatalog
    {
        return $this->catalogs->forScope($this->scope());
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
    private function page(string $code): array
    {
        return $this->catalog()->getPage($code) ?? throw new NotFoundHttpException(sprintf('Page "%s" is not editable.', $code));
    }
}
