<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Puts our templates in front of Sylius's shop ones, and keeps what they replace reachable under
 *
 * @SyliusShopOriginal, a shop's own override included, so ours can fall back to it.
 */
final class ShopTemplatesPass implements CompilerPassInterface
{
    public const ORIGINAL_NAMESPACE = 'SyliusShopOriginal';

    private const NAMESPACE = 'SyliusShop';

    public function __construct(private readonly string $directory)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig.loader.native_filesystem')) {
            return;
        }

        $loader = $container->getDefinition('twig.loader.native_filesystem');
        $calls = $loader->getMethodCalls();
        $originals = [];
        foreach ($calls as $call) {
            if (!is_array($call)) {
                continue;
            }
            $arguments = is_array($call[1] ?? null) ? $call[1] : [];
            if ('addPath' === ($call[0] ?? null) && self::NAMESPACE === ($arguments[1] ?? null)) {
                $originals[] = ['addPath', [$arguments[0] ?? null, self::ORIGINAL_NAMESPACE]];
            }
        }

        $loader->setMethodCalls([['addPath', [$this->directory, self::NAMESPACE]], ...$calls, ...$originals]);
    }
}
