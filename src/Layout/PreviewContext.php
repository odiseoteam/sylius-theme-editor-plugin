<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Layout;

use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewToken;
use Symfony\Component\HttpFoundation\RequestStack;

/** The shop renders the draft only for requests that carry a valid preview token. */
final class PreviewContext
{
    public const QUERY_PARAMETER = '_te_preview';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly PreviewToken $previewToken,
    ) {
    }

    public function isPreview(): bool
    {
        $token = $this->requestStack->getMainRequest()?->query->getString(self::QUERY_PARAMETER) ?? '';

        return '' !== $token && $this->previewToken->isValid($token);
    }

    public function getStage(): string
    {
        return $this->isPreview() ? LayoutStage::DRAFT : LayoutStage::LIVE;
    }
}
