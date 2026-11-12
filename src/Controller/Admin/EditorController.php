<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller\Admin;

use Odiseo\SyliusThemeEditorPlugin\Catalog\SectionCatalog;
use Odiseo\SyliusThemeEditorPlugin\Editor\DraftNormalizer;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorStateBuilder;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutRepository;
use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewUrlGenerator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/** @phpstan-import-type Page from SectionCatalog */
final class EditorController
{
    private const CSRF_ID = 'odiseo_theme_editor';

    private const CSRF_HEADER = 'X-CSRF-Token';

    /** Keys under this prefix are the editor's own texts; they are sent to its script without the prefix. */
    private const UI_PREFIX = 'odiseo_theme_editor.ui.';

    private const UI_SOURCE_LOCALE = 'en';

    /** Icons of the editor chrome; sections and blocks add their own. */
    private const ICONS = [
        'tabler:arrow-left', 'tabler:layout-list', 'tabler:palette', 'tabler:chevron-right', 'tabler:chevron-down',
        'tabler:device-desktop', 'tabler:device-mobile', 'tabler:arrow-back-up', 'tabler:arrow-forward-up', 'tabler:dots',
        'tabler:circle-plus', 'tabler:eye', 'tabler:eye-off', 'tabler:trash', 'tabler:copy', 'tabler:grip-vertical',
        'tabler:x', 'tabler:search', 'tabler:section', 'tabler:square', 'tabler:external-link', 'tabler:keyboard',
        'tabler:pointer', 'tabler:rotate', 'tabler:file',
    ];

    public function __construct(
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly SectionCatalog $catalog,
        private readonly EditorStateBuilder $stateBuilder,
        private readonly DraftNormalizer $draftNormalizer,
        private readonly LayoutRepository $repository,
        private readonly PreviewUrlGenerator $previewUrlGenerator,
        private readonly TranslatorInterface&TranslatorBagInterface $translator,
    ) {
    }

    public function index(): RedirectResponse
    {
        $page = array_key_first($this->catalog->getPages()) ?? throw new NotFoundHttpException('No editable pages are configured.');

        return new RedirectResponse($this->urlGenerator->generate('odiseo_theme_editor_admin_edit', ['page' => $page]));
    }

    public function edit(string $page): Response
    {
        $this->page($page);

        $config = ['csrf' => $this->csrfTokenManager->getToken(self::CSRF_ID)->getValue(), 'page' => $page, 'pages' => [], 'translations' => $this->uiTranslations()];
        foreach (['state', 'draft', 'publish', 'discard'] as $action) {
            $config[$action] = $this->urlGenerator->generate('odiseo_theme_editor_admin_' . $action, ['page' => $page]);
        }
        foreach ($this->catalog->getPages() as $code => $definition) {
            $config['pages'][] = [
                'code' => $code,
                'label' => $this->translator->trans($definition['label']),
                'icon' => $definition['icon'],
                'url' => $this->urlGenerator->generate('odiseo_theme_editor_admin_edit', ['page' => $code]),
            ];
        }

        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/admin/editor.html.twig', [
            'editor_config' => $config,
            'icons' => array_values(array_unique([...self::ICONS, ...$this->catalog->getIcons()])),
        ]));
    }

    public function state(string $page): JsonResponse
    {
        $definition = $this->page($page);
        $urls = $this->previewUrlGenerator->generate($definition) ?? throw new NotFoundHttpException('There is nothing to preview for this page.');

        return new JsonResponse(['page' => ['code' => $page, 'label' => $this->translator->trans($definition['label'])]] + $urls + $this->stateBuilder->build($page));
    }

    public function saveDraft(Request $request, string $page): JsonResponse
    {
        $this->page($page);
        $this->checkCsrf($request);

        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            throw new BadRequestHttpException('The draft must be a JSON object.');
        }

        $this->repository->replaceDrafts($this->draftNormalizer->normalize($page, $payload));

        return new JsonResponse(['hasDraft' => true]);
    }

    /** Publishes the whole theme draft, whichever page it was edited from. */
    public function publish(Request $request, string $page): JsonResponse
    {
        $this->page($page);
        $this->checkCsrf($request);
        $this->repository->publish($this->repository->draftHooks());

        return new JsonResponse(['hasDraft' => false]);
    }

    public function discard(Request $request, string $page): JsonResponse
    {
        $this->page($page);
        $this->checkCsrf($request);
        $this->repository->discard($this->repository->draftHooks());

        return new JsonResponse(['hasDraft' => false]);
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
        return $this->catalog->getPage($code) ?? throw new NotFoundHttpException(sprintf('Page "%s" is not editable.', $code));
    }

    private function checkCsrf(Request $request): void
    {
        $token = new CsrfToken(self::CSRF_ID, (string) $request->headers->get(self::CSRF_HEADER));
        if (!$this->csrfTokenManager->isTokenValid($token)) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }
}
