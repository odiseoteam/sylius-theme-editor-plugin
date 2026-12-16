<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Menu;

use Sylius\Bundle\UiBundle\Menu\Event\MenuBuilderEvent;

final class AdminMenuListener
{
    public function addAdminMenuItems(MenuBuilderEvent $event): void
    {
        $design = $event->getMenu()
            ->addChild('theme_editor')
            ->setLabel('odiseo_theme_editor.menu.header')
            ->setLabelAttribute('icon', 'tabler:layout-dashboard')
        ;

        $design
            ->addChild('editor', ['route' => 'odiseo_theme_editor_admin_index', 'extras' => ['routes' => [
                ['route' => 'odiseo_theme_editor_admin_edit'],
            ]]])
            ->setLabel('odiseo_theme_editor.menu.editor')
            ->setLabelAttribute('icon', 'tabler:brush')
        ;

        $design
            ->addChild('pages', ['route' => 'odiseo_theme_editor_admin_page_index', 'extras' => ['routes' => [
                ['route' => 'odiseo_theme_editor_admin_page_create'],
                ['route' => 'odiseo_theme_editor_admin_page_update'],
            ]]])
            ->setLabel('odiseo_theme_editor.menu.pages')
            ->setLabelAttribute('icon', 'tabler:file-text')
        ;
    }
}
