<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Preview;

use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewToken;
use PHPUnit\Framework\TestCase;

final class PreviewTokenTest extends TestCase
{
    public function testItAcceptsItsOwnTokenUntilItExpires(): void
    {
        $token = (new PreviewToken('secret'))->create(1000);

        self::assertTrue((new PreviewToken('secret'))->isValid($token, 1000));
        self::assertTrue((new PreviewToken('secret'))->isValid($token, 8200));
        self::assertFalse((new PreviewToken('secret'))->isValid($token, 8201));
    }

    public function testItRejectsForgedTokens(): void
    {
        $token = (new PreviewToken('secret'))->create(1000);
        [$expires] = explode('.', $token);

        self::assertFalse((new PreviewToken('another secret'))->isValid($token, 1000));
        self::assertFalse((new PreviewToken('secret'))->isValid(((int) $expires + 3600) . '.' . explode('.', $token)[1], 1000));
        self::assertFalse((new PreviewToken('secret'))->isValid('1', 1000));
        self::assertFalse((new PreviewToken('secret'))->isValid('', 1000));
    }
}
