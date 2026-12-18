<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin;

use Odiseo\SyliusThemeEditorPlugin\DependencyInjection\Compiler\LayoutAwareHookablesRegistryPass;
use Odiseo\SyliusThemeEditorPlugin\DependencyInjection\Compiler\ShopTemplatesPass;
use Sylius\Bundle\CoreBundle\Application\SyliusPluginTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class OdiseoSyliusThemeEditorPlugin extends Bundle
{
    use SyliusPluginTrait;

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new LayoutAwareHookablesRegistryPass());
        $container->addCompilerPass(new ShopTemplatesPass($this->getPath() . '/templates/override/shop'));
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
