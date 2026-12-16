<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Preview;

use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewToken;
use PHPUnit\Framework\TestCase;

final class PreviewTokenTest extends TestCase
{
    public function testItGivesBackItsChannel(): void
    {
        $tokens = new PreviewToken('secret');

        self::assertSame('WEB', $tokens->read($tokens->create('WEB', 1000), 1000));
        self::assertSame('web.eu-1', $tokens->read($tokens->create('web.eu-1', 1000), 1000));
    }

    public function testATokenForAnotherChannelIsNotAccepted(): void
    {
        $tokens = new PreviewToken('secret');
        $token = str_replace('WEB', 'B2B', $tokens->create('WEB', 1000));

        self::assertStringContainsString('B2B', $token);
        self::assertNull($tokens->read($token, 1000));
    }

    public function testAnExpiredTokenIsRejected(): void
    {
        $tokens = new PreviewToken('secret');
        $token = $tokens->create('WEB', 1000);

        self::assertSame('WEB', $tokens->read($token, 8200));
        self::assertNull($tokens->read($token, 8201));
    }

    public function testItRejectsForgedTokens(): void
    {
        $tokens = new PreviewToken('secret');
        $token = $tokens->create('WEB', 1000);

        self::assertNull((new PreviewToken('another secret'))->read($token, 1000));
        self::assertNull($tokens->read(str_replace('8200', '9200', $token), 1000));
        self::assertNull($tokens->read('1', 1000));
        self::assertNull($tokens->read('', 1000));
    }
}
