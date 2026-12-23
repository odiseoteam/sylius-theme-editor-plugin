<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Controller\Admin;

use Sylius\Component\Core\Model\AdminUserInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** Who is signed in, as the history shows it. */
final class EditorAuthor
{
    private const LENGTH = 255;

    public function __construct(private readonly TokenStorageInterface $tokenStorage)
    {
    }

    public function name(): ?string
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        $name = $user instanceof AdminUserInterface ? trim($user->getFirstName() . ' ' . $user->getLastName()) : '';
        if ('' === $name) {
            $name = $user?->getUserIdentifier() ?? '';
        }

        return '' === $name ? null : mb_substr($name, 0, self::LENGTH);
    }
}
