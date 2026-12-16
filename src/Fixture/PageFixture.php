<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Fixture;

use Doctrine\Persistence\ObjectManager;
use Odiseo\SyliusThemeEditorPlugin\Entity\PageInterface;
use Odiseo\SyliusThemeEditorPlugin\Repository\PageRepositoryInterface;
use Sylius\Bundle\FixturesBundle\Fixture\AbstractFixture;
use Sylius\Component\Locale\Model\LocaleInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;

final class PageFixture extends AbstractFixture
{
    /**
     * @param FactoryInterface<PageInterface> $pageFactory
     * @param RepositoryInterface<LocaleInterface> $localeRepository
     */
    public function __construct(
        private readonly FactoryInterface $pageFactory,
        private readonly PageRepositoryInterface $pageRepository,
        private readonly RepositoryInterface $localeRepository,
        private readonly ObjectManager $pageManager,
    ) {
    }

    public function getName(): string
    {
        return 'theme_editor_page';
    }

    /** @param array{code: string, title: string, slug: string, content: string, enabled: bool} $options */
    public function load(array $options): void
    {
        $page = $this->pageRepository->findOneByCode($options['code']) ?? $this->pageFactory->createNew();
        $page->setCode($options['code']);
        $page->setEnabled($options['enabled']);

        // The same text in every locale: one without it would show a blank page.
        foreach ($this->localeRepository->findAll() as $locale) {
            $page->setCurrentLocale((string) $locale->getCode());
            $page->setFallbackLocale((string) $locale->getCode());
            $translation = $page->getTranslation();
            $translation->setTitle($options['title']);
            $translation->setSlug($options['slug']);
            $translation->setContent($options['content']);
        }

        $this->pageManager->persist($page);
        $this->pageManager->flush();
    }

    protected function configureOptionsNode(ArrayNodeDefinition $optionsNode): void
    {
        $children = $optionsNode->children();
        foreach (['code', 'title', 'slug'] as $name) {
            $children->scalarNode($name)->isRequired()->cannotBeEmpty();
        }
        $children->scalarNode('content')->defaultValue('');
        $children->booleanNode('enabled')->defaultTrue();
    }
}
