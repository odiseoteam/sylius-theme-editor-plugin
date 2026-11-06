<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

/** Signed, expiring token that lets the shop render the draft layout. */
final class PreviewToken
{
    private const TTL = 7200;

    public function __construct(private readonly string $secret)
    {
    }

    public function create(?int $now = null): string
    {
        $expires = ($now ?? time()) + self::TTL;

        return $expires . '.' . $this->sign($expires);
    }

    public function isValid(string $token, ?int $now = null): bool
    {
        [$expires, $signature] = explode('.', $token, 2) + ['', ''];
        if (!ctype_digit($expires) || (int) $expires < ($now ?? time())) {
            return false;
        }

        return hash_equals($this->sign((int) $expires), $signature);
    }

    private function sign(int $expires): string
    {
        return hash_hmac('sha256', 'odiseo_theme_editor_preview|' . $expires, $this->secret);
    }
}
