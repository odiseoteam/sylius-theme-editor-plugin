<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Fixture;

use Doctrine\Persistence\ObjectManager;
use Odiseo\SyliusThemeEditorPlugin\Content\MediaLibrary;
use Odiseo\SyliusThemeEditorPlugin\Layout\DocumentRevision;
use Odiseo\SyliusThemeEditorPlugin\Layout\LayoutStorageInterface;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScope;
use Odiseo\SyliusThemeEditorPlugin\Scope\LayoutScopeResolverInterface;
use Sylius\Bundle\FixturesBundle\Fixture\AbstractFixture;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Model\LocaleInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\FileLocatorInterface;

/**
 * Publishes a layout, and leaves another one as a draft. Zones are written as they are stored.
 *
 * @phpstan-import-type Document from LayoutStorageInterface
 */
final class LayoutFixture extends AbstractFixture
{
    private const MEDIA_PREFIX = 'media:';

    /**
     * @param ChannelRepositoryInterface<ChannelInterface> $channelRepository
     * @param RepositoryInterface<LocaleInterface> $localeRepository
     */
    public function __construct(
        private readonly LayoutStorageInterface $storage,
        private readonly LayoutScopeResolverInterface $scopes,
        private readonly ChannelRepositoryInterface $channelRepository,
        private readonly MediaLibrary $mediaLibrary,
        private readonly FileLocatorInterface $fileLocator,
        private readonly RepositoryInterface $localeRepository,
        private readonly ObjectManager $channelManager,
    ) {
    }

    public function getName(): string
    {
        return 'theme_editor_layout';
    }

    /** @param array{channel: string|null, theme: array<string, mixed>, zones: array<string, Document>, draft_zones: array<string, Document>, images: array<string, string>, locales: list<string>} $options */
    public function load(array $options): void
    {
        $images = $this->import($options['images']);
        $published = array_map(static fn (array $document): array => self::withImages($document, $images), $options['zones']);
        if ([] !== $options['theme']) {
            $published[LayoutStorageInterface::THEME_ZONE] = ['settings' => self::withImages($options['theme'], $images)];
        }
        $draft = array_map(static fn (array $document): array => self::withImages($document, $images), $options['draft_zones']);

        $criteria = null === $options['channel'] ? ['enabled' => true] : ['code' => $options['channel']];
        $locales = [] === $options['locales'] ? [] : $this->localeRepository->findBy(['code' => $options['locales']]);
        foreach ($this->channelRepository->findBy($criteria) as $channel) {
            foreach ($locales as $locale) {
                $channel->addLocale($locale);
            }
            $scope = $this->scopes->forChannel($channel);
            $this->storage->discard($scope);
            $this->save($scope, $published);
            $this->storage->publish($scope, []);
            $this->save($scope, $draft);
        }
        $this->channelManager->flush();
    }

    protected function configureOptionsNode(ArrayNodeDefinition $optionsNode): void
    {
        $children = $optionsNode->children();
        $children->scalarNode('channel')->defaultNull()->info('A channel code; every enabled channel when null.');
        foreach (['theme', 'zones', 'draft_zones', 'images'] as $name) {
            $node = $children->arrayNode($name);
            $node->normalizeKeys(false);
            $node->useAttributeAsKey('name');
            $node->defaultValue([]);
            $node->variablePrototype();
        }
        $children->arrayNode('locales')->info('Languages to add to those channels, among the ones the shop has.')->scalarPrototype();
    }

    /** @param array<string, Document> $documents */
    private function save(LayoutScope $scope, array $documents): void
    {
        $this->storage->saveDraft($scope, $documents, array_map(DocumentRevision::of(...), $this->storage->working($scope)));
    }

    /**
     * @param array<string, string> $paths
     *
     * @return array<string, string> the address of each image, by name
     */
    private function import(array $paths): array
    {
        $images = [];
        foreach ($paths as $name => $path) {
            try {
                $images[$name] = $this->mediaLibrary->import((string) $this->fileLocator->locate($path))['url'];
            } catch (\InvalidArgumentException) {
                // The demo borrows photos from Sylius, and not every version has the same ones.
            }
        }

        return $images;
    }

    /**
     * Turns "media:name" into the address of that image, and leaves out the ones there are not.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, mixed> $values
     * @param array<string, string> $images
     *
     * @return array<TKey, mixed>
     */
    private static function withImages(array $values, array $images): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $value = self::withImages($value, $images);
            } elseif (is_string($value) && str_starts_with($value, self::MEDIA_PREFIX)) {
                $value = $images[substr($value, strlen(self::MEDIA_PREFIX))] ?? null;
                if (null === $value) {
                    continue;
                }
            }
            $result[$key] = $value;
        }

        return $result;
    }
}
