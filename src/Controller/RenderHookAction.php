<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller;

use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * Renders a single shop hook, so the editor preview can swap one part of the page without a reload.
 * Hooks of a resource page get the same context the page passes them (POC: product pages only).
 */
final class RenderHookAction
{
    /** @param ProductRepositoryInterface<ProductInterface> $productRepository */
    public function __construct(
        private readonly Environment $twig,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly ProductRepositoryInterface $productRepository,
    ) {
    }

    public function __invoke(Request $request, string $hook): Response
    {
        return new Response($this->twig->render('@OdiseoSyliusThemeEditorPlugin/shop/render_hook.html.twig', [
            'hook_name' => $hook,
            'hook_context' => $this->resolveContext($request),
        ]));
    }

    /** @return array<string, mixed> */
    private function resolveContext(Request $request): array
    {
        $slug = $request->query->getString('product');
        if ('' === $slug) {
            return [];
        }

        $channel = $this->channelContext->getChannel();
        \assert($channel instanceof ChannelInterface);

        $product = $this->productRepository->findOneByChannelAndSlug($channel, $this->localeContext->getLocaleCode(), $slug);
        if (null === $product) {
            throw new NotFoundHttpException(sprintf('Product "%s" not found.', $slug));
        }

        // The product page also passes the resource request configuration; its templates only read the request.
        return ['product' => $product, 'configuration' => ['request' => $request]];
    }
}
