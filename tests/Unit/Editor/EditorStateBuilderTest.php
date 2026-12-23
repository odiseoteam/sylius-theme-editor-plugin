<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Editor;

use Odiseo\SyliusThemeEditorPlugin\Editor\CodeLayout;
use Odiseo\SyliusThemeEditorPlugin\Editor\EditorStateBuilder;
use Odiseo\SyliusThemeEditorPlugin\Editor\Presets;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use PHPUnit\Framework\TestCase;
use Sylius\TwigHooks\Hookable\HookableTemplate;
use Sylius\TwigHooks\Hookable\Merger\HookableMerger;
use Sylius\TwigHooks\Registry\HookablesRegistry;
use Symfony\Component\Translation\IdentityTranslator;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Layout\InMemoryLayoutStorage;

final class EditorStateBuilderTest extends TestCase
{
    /** With two, a change saved in between would come with a revision that says it was seen. */
    public function testThePageAndItsRevisionsComeFromOneReading(): void
    {
        $storage = new InMemoryLayoutStorage();
        $registry = new HookablesRegistry([new HookableTemplate(CatalogFactory::HOME, 'banner', 'banner.html.twig')], new HookableMerger());
        $translator = new IdentityTranslator();

        (new EditorStateBuilder(new CodeLayout($registry), $storage, CatalogFactory::provider(), new Presets($translator), $translator))
            ->build(new LayoutScope('channel:WEB'), 'home');

        self::assertSame(1, $storage->workingReads);
    }
}
