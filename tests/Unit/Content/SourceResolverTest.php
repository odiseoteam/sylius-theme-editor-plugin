<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Content;

use Odiseo\SyliusThemeEditorPlugin\Content\RichTextSanitizer;
use Odiseo\SyliusThemeEditorPlugin\Content\SourceResolver;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Tests\Odiseo\SyliusThemeEditorPlugin\Unit\CatalogFactory;

final class SourceResolverTest extends TestCase
{
    private SourceResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new SourceResolver(
            CatalogFactory::provider(),
            PropertyAccess::createPropertyAccessor(),
            new RichTextSanitizer(),
            new RequestStack(),
            $this->createStub(TaxonRepositoryInterface::class),
            $this->createStub(LocaleContextInterface::class),
        );
    }

    public function testConnectedFieldsShowTheDataOfThePage(): void
    {
        $product = new class() {
            public string $name = 'T-shirt';

            public string $description = '<p>Soft <b>cotton</b></p>';
        };

        self::assertSame(
            ['text' => 'T-shirt', 'size' => 'h2'],
            $this->resolver->apply('heading', ['text' => 'Fixed', 'size' => 'h2'], ['text' => 'product.name'], ['product' => $product]),
        );
        // A plain field gets the text of a rich source; a rich field gets it as written.
        self::assertSame(['text' => 'Soft cotton'], $this->resolver->apply('heading', [], ['text' => 'product.description'], ['product' => $product]));
        self::assertSame(['text' => '<p>Soft <b>cotton</b></p>'], $this->resolver->apply('text', [], ['text' => 'product.description'], ['product' => $product]));
    }

    public function testAMissingSourceLeavesTheFieldEmpty(): void
    {
        self::assertSame(['text' => ''], $this->resolver->apply('heading', ['text' => 'Fixed'], ['text' => 'product.name'], []));
        self::assertSame(['text' => ''], $this->resolver->apply('heading', [], ['text' => 'product.unknown'], ['product' => new \stdClass()]));
        self::assertSame(['text' => 'Fixed'], $this->resolver->apply('heading', ['text' => 'Fixed'], [], []));
    }
}
