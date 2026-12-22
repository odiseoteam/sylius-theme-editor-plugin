<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\DependencyInjection;

use Odiseo\SyliusThemeEditorPlugin\DependencyInjection\Compiler\ShopTemplatesPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

final class ShopTemplatesPassTest extends TestCase
{
    public function testOursComeFirstAndTheOthersStayReachable(): void
    {
        $container = new ContainerBuilder();
        $loader = (new Definition())
            ->addMethodCall('addPath', ['/app/templates/bundles/SyliusShopBundle', 'SyliusShop'])
            ->addMethodCall('addPath', ['/vendor/shop', 'SyliusShop'])
            ->addMethodCall('addPath', ['/vendor/shop', '!SyliusShop'])
            ->addMethodCall('addPath', ['/vendor/admin', 'SyliusAdmin']);
        $container->setDefinition('twig.loader.native_filesystem', $loader);

        (new ShopTemplatesPass('/plugin/templates/override/shop'))->process($container);

        self::assertSame([
            ['/plugin/templates/override/shop', 'SyliusShop'],
            ['/app/templates/bundles/SyliusShopBundle', 'SyliusShop'],
            ['/vendor/shop', 'SyliusShop'],
            ['/vendor/shop', '!SyliusShop'],
            ['/vendor/admin', 'SyliusAdmin'],
            ['/app/templates/bundles/SyliusShopBundle', 'SyliusShopOriginal'],
            ['/vendor/shop', 'SyliusShopOriginal'],
        ], array_column($loader->getMethodCalls(), 1));
    }

    public function testWithoutTheLoaderItDoesNothing(): void
    {
        $container = new ContainerBuilder();

        (new ShopTemplatesPass('/plugin/templates/override/shop'))->process($container);

        self::assertFalse($container->hasDefinition('twig.loader.native_filesystem'));
    }
}
