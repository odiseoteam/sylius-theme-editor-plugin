<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Preview;

/** Signed, expiring token that lets the shop render the draft layout of a channel. */
final class PreviewToken
{
    private const TTL = 7200;

    public function __construct(private readonly string $secret)
    {
    }

    public function create(string $channelCode, ?int $now = null): string
    {
        $expires = (string) (($now ?? time()) + self::TTL);

        return implode('.', [$expires, $this->sign($expires, $channelCode), $channelCode]);
    }

    /** The channel code of a valid token; null when it is forged or expired. */
    public function read(string $token, ?int $now = null): ?string
    {
        // The code goes last: it may have dots of its own.
        [$expires, $signature, $channelCode] = explode('.', $token, 3) + ['', '', ''];
        if (!ctype_digit($expires) || (int) $expires < ($now ?? time())) {
            return null;
        }

        return hash_equals($this->sign($expires, $channelCode), $signature) ? $channelCode : null;
    }

    private function sign(string $expires, string $channelCode): string
    {
        return hash_hmac('sha256', implode('|', ['odiseo_theme_editor_preview', $expires, $channelCode]), $this->secret);
    }
}
