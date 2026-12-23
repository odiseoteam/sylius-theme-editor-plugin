<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Repository;

use Odiseo\SyliusThemeEditorPlugin\Entity\PageInterface;
use Sylius\Bundle\ResourceBundle\Doctrine\ORM\EntityRepository;

class PageRepository extends EntityRepository implements PageRepositoryInterface
{
    public function findOneByCode(string $code): ?PageInterface
    {
        $page = $this->findOneBy(['code' => $code]);

        return $page instanceof PageInterface ? $page : null;
    }

    public function findOneEnabledBySlug(string $slug, string $locale): ?PageInterface
    {
        // Without selecting the translation: the page would come with that one only.
        $page = $this->createQueryBuilder('o')
            ->innerJoin('o.translations', 'translation', 'WITH', 'translation.locale = :locale')
            ->andWhere('translation.slug = :slug')
            ->andWhere('o.enabled = true')
            ->setParameter('locale', $locale)
            ->setParameter('slug', $slug)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;

        return $page instanceof PageInterface ? $page : null;
    }

    public function findLatestEnabled(string $locale): ?PageInterface
    {
        $page = $this->createQueryBuilder('o')
            ->innerJoin('o.translations', 'translation', 'WITH', 'translation.locale = :locale')
            ->andWhere('translation.slug IS NOT NULL')
            ->andWhere('o.enabled = true')
            ->setParameter('locale', $locale)
            ->orderBy('o.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;

        return $page instanceof PageInterface ? $page : null;
    }

    public function findByTitlePart(string $phrase, string $locale, int $limit): array
    {
        /** @var list<PageInterface> $pages */
        $pages = $this->createQueryBuilder('o')
            ->innerJoin('o.translations', 'translation', 'WITH', 'translation.locale = :locale')
            ->andWhere('translation.title LIKE :title')
            ->setParameter('locale', $locale)
            ->setParameter('title', '%' . addcslashes($phrase, '%_\\') . '%')
            ->orderBy('translation.title', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult()
        ;

        return $pages;
    }
}
