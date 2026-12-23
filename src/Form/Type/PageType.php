<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Form\Type;

use Sylius\Bundle\ResourceBundle\Form\EventSubscriber\AddCodeFormSubscriber;
use Sylius\Bundle\ResourceBundle\Form\Type\AbstractResourceType;
use Sylius\Bundle\ResourceBundle\Form\Type\ResourceTranslationsType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;

final class PageType extends AbstractResourceType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->addEventSubscriber(new AddCodeFormSubscriber())
            ->add('enabled', CheckboxType::class, [
                'required' => false,
                'label' => 'sylius.ui.enabled',
            ])
            ->add('hiddenFromSearch', CheckboxType::class, [
                'required' => false,
                'label' => 'odiseo_theme_editor.page_form.hidden_from_search',
                'help' => 'odiseo_theme_editor.page_form.hidden_from_search_help',
            ])
            ->add('translations', ResourceTranslationsType::class, [
                'entry_type' => PageTranslationType::class,
                'label' => 'odiseo_theme_editor.page_form.content',
            ])
        ;
    }

    public function getBlockPrefix(): string
    {
        return 'odiseo_theme_editor_page';
    }
}
