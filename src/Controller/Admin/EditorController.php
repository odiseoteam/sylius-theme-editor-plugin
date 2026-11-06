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
use Twig\Environment;

/** @phpstan-import-type Page from SectionCatalog */
final class EditorController
{
    private const CSRF_ID = 'odiseo_theme_editor';

    private const CSRF_HEADER = 'X-CSRF-Token';

    public function __construct(
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly SectionCatalog $catalog,
        private readonly EditorStateBuilder $stateBuilder,
        private readonly DraftNormalizer $draftNormalizer,
        private readonly LayoutRepository $repository,
        private readonly PreviewUrlGenerator $previewUrlGenerator,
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

        $urls = [];
        foreach (['state', 'draft', 'publish', 'discard'] as $action) {
            $urls[$action] = $this->urlGenerator->generate('odiseo_theme_editor_admin_' . $action, ['page' => $page]);
        }

        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/admin/editor.html.twig', [
            'current_page' => $page,
            'pages' => $this->catalog->getPages(),
            'editor_config' => $urls + ['csrf' => $this->csrfTokenManager->getToken(self::CSRF_ID)->getValue()],
        ]));
    }

    public function state(string $page): JsonResponse
    {
        $definition = $this->page($page);
        $urls = $this->previewUrlGenerator->generate($definition) ?? throw new NotFoundHttpException('There is nothing to preview for this page.');

        return new JsonResponse(['page' => ['code' => $page, 'hook' => $definition['hook']]] + $urls + $this->stateBuilder->build($definition['hook']));
    }

    public function saveDraft(Request $request, string $page): JsonResponse
    {
        $hook = $this->page($page)['hook'];
        $this->checkCsrf($request);

        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            throw new BadRequestHttpException('The draft must be a JSON object.');
        }

        $this->repository->replaceDraft($hook, $this->draftNormalizer->normalize($hook, $payload));

        return new JsonResponse(['hasDraft' => true]);
    }

    public function publish(Request $request, string $page): JsonResponse
    {
        $hook = $this->page($page)['hook'];
        $this->checkCsrf($request);
        $this->repository->publish($hook);

        return new JsonResponse(['hasDraft' => false]);
    }

    public function discard(Request $request, string $page): JsonResponse
    {
        $hook = $this->page($page)['hook'];
        $this->checkCsrf($request);
        $this->repository->discardDraft($hook);

        return new JsonResponse(['hasDraft' => false]);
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
