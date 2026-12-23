<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\DependencyInjection;

use Odiseo\SyliusThemeEditorPlugin\DependencyInjection\OdiseoSyliusThemeEditorExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/** The tools are added to the MCP server of the admin, when it is there. */
final class McpToolsTest extends TestCase
{
    private const OURS = 'Odiseo\\SyliusThemeEditorPlugin\\Mcp\\';

    private const SERVER = ['servers' => ['sylius_admin' => ['http' => ['path' => '/mcp/admin'], 'registry' => ['tools' => ['Sylius\\AdminMcpServerPlugin\\Tool\\']]]]];

    public function testTheyJoinTheServerOfTheAdmin(): void
    {
        $container = $this->container([self::SERVER]);

        self::assertCount(6, $container->findTaggedServiceIds('mcp.tool'));
        self::assertSame([['servers' => ['sylius_admin' => ['registry' => ['tools' => [self::OURS]]]]], self::SERVER], $container->getExtensionConfig('mcp'));
    }

    public function testWithoutThePluginThereAreNone(): void
    {
        $container = $this->container([self::SERVER], bundles: []);

        self::assertSame([], $container->findTaggedServiceIds('mcp.tool'));
        self::assertSame([self::SERVER], $container->getExtensionConfig('mcp'));
    }

    public function testTheyCanBeTurnedOff(): void
    {
        $container = $this->container([self::SERVER], ['mcp' => ['enabled' => false]]);

        self::assertSame([], $container->findTaggedServiceIds('mcp.tool'));
        self::assertSame([self::SERVER], $container->getExtensionConfig('mcp'));
    }

    public function testAParameterCanTurnThemOff(): void
    {
        self::assertSame([self::SERVER], $this->container([self::SERVER], ['mcp' => ['enabled' => '%app.mcp%']], parameters: ['app.mcp' => false])->getExtensionConfig('mcp'));
    }

    /** Nothing about them may get in the way of a shop that does not use them. */
    public function testWithoutThePluginTheirConfigurationIsNotEvenRead(): void
    {
        $this->expectNotToPerformAssertions();

        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', []);
        $extension = new OdiseoSyliusThemeEditorExtension();
        $container->registerExtension($extension);
        $container->loadFromExtension('odiseo_sylius_theme_editor', ['mcp' => ['enabled' => '%env(bool:APP_MCP)%']]);
        $extension->prepend($container);
    }

    /** A server nobody configured would be one more, without the sign-in of the admin. */
    public function testTheyNeverCreateAServer(): void
    {
        foreach ([[], [['servers' => ['other' => ['registry' => '*']]]]] as $configs) {
            self::assertSame($configs, $this->container($configs)->getExtensionConfig('mcp'));
        }
    }

    /** @param array<string, mixed>|string $registry */
    #[DataProvider('provideWildcards')]
    public function testAServerThatTakesEverythingIsLeftAsItIs(array|string $registry): void
    {
        $config = ['servers' => ['sylius_admin' => ['registry' => $registry]]];

        $container = $this->container([$config]);

        self::assertCount(6, $container->findTaggedServiceIds('mcp.tool'));
        self::assertSame([$config], $container->getExtensionConfig('mcp'));
    }

    /** @return iterable<string, array{array<int|string, mixed>|string}> */
    public static function provideWildcards(): iterable
    {
        yield 'everything' => ['*'];
        yield 'a list' => [['*']];
        yield 'every tool' => [['tools' => '*']];
        yield 'a list of tools' => [['tools' => ['*'], 'prompts' => ['some']]];
    }

    /**
     * @param list<array<string, mixed>> $mcp
     * @param array<string, mixed> $ours
     * @param array<string, string> $bundles
     * @param array<string, bool> $parameters
     */
    private function container(array $mcp, array $ours = [], array $bundles = ['SyliusAdminMcpServerPlugin' => 'Sylius\\AdminMcpServerPlugin\\SyliusAdminMcpServerPlugin'], array $parameters = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        foreach ($parameters as $name => $value) {
            $container->setParameter($name, $value);
        }
        $container->registerExtension(new class() extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'mcp';
            }
        });
        foreach (array_reverse($mcp) as $config) {
            $container->prependExtensionConfig('mcp', $config);
        }
        $extension = new OdiseoSyliusThemeEditorExtension();
        $container->registerExtension($extension);
        $container->loadFromExtension('odiseo_sylius_theme_editor', $ours);

        $extension->prepend($container);
        /** @var array<array<string, mixed>> $configs */
        $configs = $container->getParameterBag()->resolveValue($container->getExtensionConfig('odiseo_sylius_theme_editor'));
        $extension->load($configs, $container);

        return $container;
    }
}
