<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller;

use Odiseo\SyliusThemeEditorPlugin\Repository\PageRepositoryInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

final class PageShowAction
{
    public function __construct(
        private readonly Environment $twig,
        private readonly PageRepositoryInterface $pageRepository,
        private readonly LocaleContextInterface $localeContext,
    ) {
    }

    public function __invoke(string $slug): Response
    {
        $page = $this->pageRepository->findOneEnabledBySlug($slug, $this->localeContext->getLocaleCode())
            ?? throw new NotFoundHttpException(sprintf('There is no page "%s".', $slug));

        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/shop/page/show.html.twig', ['page' => $page]));
    }
}
