<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Form\Type;

use Sylius\Bundle\ResourceBundle\Form\Type\AbstractResourceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class PageTranslationType extends AbstractResourceType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('title', TextType::class, [
                'label' => 'odiseo_theme_editor.page_form.title',
            ])
            ->add('slug', TextType::class, [
                'label' => 'odiseo_theme_editor.page_form.slug',
            ])
            ->add('content', TextareaType::class, [
                'required' => false,
                'label' => 'odiseo_theme_editor.page_form.body',
                'help' => 'odiseo_theme_editor.page_form.body_help',
                'attr' => ['rows' => 14],
            ])
            ->add('metaTitle', TextType::class, [
                'required' => false,
                'label' => 'odiseo_theme_editor.page_form.meta_title',
                'help' => 'odiseo_theme_editor.page_form.meta_title_help',
            ])
            ->add('metaDescription', TextareaType::class, [
                'required' => false,
                'label' => 'odiseo_theme_editor.page_form.meta_description',
                'help' => 'odiseo_theme_editor.page_form.meta_description_help',
                // Sylius makes every one as tall as the body.
                'attr' => ['rows' => 3, 'style' => 'min-height: 0; height: auto'],
            ])
        ;
    }

    public function getBlockPrefix(): string
    {
        return 'odiseo_theme_editor_page_translation';
    }
}
