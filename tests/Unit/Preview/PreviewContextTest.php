<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Preview;

use Odiseo\SyliusThemeEditorPlugin\Layout\PreviewContext;
use Odiseo\SyliusThemeEditorPlugin\Preview\PreviewToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class PreviewContextTest extends TestCase
{
    private PreviewToken $tokens;

    protected function setUp(): void
    {
        $this->tokens = new PreviewToken('secret');
    }

    public function testAPageWithATokenIsThePreviewOfItsChannel(): void
    {
        $context = $this->context(Request::create('/en_US/?_te_preview=' . $this->tokens->create('WEB')));

        self::assertTrue($context->isPreview());
        self::assertSame('WEB', $context->getChannelCode());
    }

    #[DataProvider('shopLiveComponentRoutes')]
    public function testALiveComponentRequestInheritsThePreviewOfItsPage(string $route): void
    {
        $context = $this->context($this->requestFrom('http://localhost/en_US/products/tee?_te_preview=' . $this->tokens->create('WEB'), $route));

        self::assertTrue($context->isPreview());
        self::assertSame('WEB', $context->getChannelCode());
    }

    /** @return iterable<string, array{string}> */
    public static function shopLiveComponentRoutes(): iterable
    {
        yield 'shop' => ['sylius_shop_live_component'];
        yield 'account' => ['sylius_shop_account_live_component'];
        yield 'default' => ['ux_live_component'];
    }

    public function testAnotherRequestDoesNotTrustTheReferer(): void
    {
        $referer = 'http://localhost/en_US/?_te_preview=' . $this->tokens->create('WEB');

        self::assertFalse($this->context($this->requestFrom($referer, 'sylius_shop_homepage'))->isPreview());
        self::assertFalse($this->context($this->requestFrom($referer, 'sylius_admin_live_component'))->isPreview());
    }

    public function testALiveComponentOfAnOrdinaryPageIsNotAPreview(): void
    {
        foreach (['', 'http://localhost/en_US/', 'http://localhost/?_te_preview=forged', 'http://localhost/?_te_preview[]=x', 'http:///'] as $referer) {
            self::assertFalse($this->context($this->requestFrom($referer, 'sylius_shop_live_component'))->isPreview(), $referer);
        }
    }

    private function requestFrom(string $referer, string $route): Request
    {
        $request = Request::create('/en_US/_components/add_to_cart', 'POST', server: ['HTTP_REFERER' => $referer]);
        $request->attributes->set('_route', $route);

        return $request;
    }

    private function context(Request $request): PreviewContext
    {
        $requests = new RequestStack();
        $requests->push($request);

        return new PreviewContext($requests, $this->tokens);
    }
}
