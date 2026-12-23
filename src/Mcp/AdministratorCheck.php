<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Mcp;

use Mcp\Exception\ToolCallException;
use Sylius\Component\Core\Model\AdminUserInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Lets only administrators through. The server checks who calls before the tools run, but on the
 * address it knows: if a shop serves it on another one, these tools must not answer to anybody.
 */
final class AdministratorCheck
{
    /** Where the MCP server of the admin leaves who it authenticated. */
    private const ATTRIBUTE = '_mcp_oauth_admin_user';

    public function __construct(
        private readonly RequestStack $requests,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    /** @throws ToolCallException */
    public function __invoke(): void
    {
        $user = $this->requests->getMainRequest()?->attributes->get(self::ATTRIBUTE) ?? $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof AdminUserInterface || !$user->isEnabled()) {
            throw new ToolCallException('Only an administrator of the shop can use this. Connect again, signing in to the admin.');
        }
    }
}
