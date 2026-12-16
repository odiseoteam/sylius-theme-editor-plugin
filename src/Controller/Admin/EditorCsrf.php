<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller\Admin;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** The token every write made by the editor carries in a header. */
final class EditorCsrf
{
    private const ID = 'odiseo_theme_editor';

    private const HEADER = 'X-CSRF-Token';

    public function __construct(private readonly CsrfTokenManagerInterface $csrfTokenManager)
    {
    }

    public function token(): string
    {
        return $this->csrfTokenManager->getToken(self::ID)->getValue();
    }

    public function check(Request $request): void
    {
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(self::ID, (string) $request->headers->get(self::HEADER)))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }
}
