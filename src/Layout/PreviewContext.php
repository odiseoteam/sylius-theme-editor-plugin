<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewToken;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/** The shop renders the draft only for requests that carry a valid preview token. */
final class PreviewContext
{
    public const QUERY_PARAMETER = '_te_preview';

    /** They render a part of a page that is already open: the token is in the address of that page. */
    private const LIVE_COMPONENT_ROUTES = ['sylius_shop_live_component', 'sylius_shop_account_live_component', 'ux_live_component'];

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly PreviewToken $previewToken,
    ) {
    }

    public function isPreview(): bool
    {
        return null !== $this->getChannelCode();
    }

    /** The channel being previewed; null outside the preview. */
    public function getChannelCode(): ?string
    {
        $request = $this->requestStack->getMainRequest();
        $token = null === $request ? '' : $this->token($request);

        return '' === $token ? null : $this->previewToken->read($token);
    }

    private function token(Request $request): string
    {
        $query = $request->query->all();
        if (in_array($request->attributes->get('_route'), self::LIVE_COMPONENT_ROUTES, true)) {
            parse_str((string) parse_url((string) $request->headers->get('referer'), \PHP_URL_QUERY), $query);
        }
        $token = $query[self::QUERY_PARAMETER] ?? '';

        return is_string($token) ? $token : '';
    }
}
