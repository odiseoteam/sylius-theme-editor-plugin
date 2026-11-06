<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Menu;

use Sylius\Bundle\UiBundle\Menu\Event\MenuBuilderEvent;

final class AdminMenuListener
{
    public function __invoke(MenuBuilderEvent $event): void
    {
        $design = $event->getMenu()
            ->addChild('theme_editor')
            ->setLabel('Diseño de la tienda')
            ->setLabelAttribute('icon', 'tabler:layout-dashboard')
        ;

        $design
            ->addChild('editor', ['route' => 'odiseo_theme_editor_admin_index', 'extras' => ['routes' => [
                ['route' => 'odiseo_theme_editor_admin_edit'],
            ]]])
            ->setLabel('Editor visual')
            ->setLabelAttribute('icon', 'tabler:brush')
        ;
    }
}
