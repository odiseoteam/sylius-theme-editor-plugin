<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Odiseo\SyliusThemeEditorPlugin\Entity\Page;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FormField;

final class PageFormTest extends ThemeEditorTestCase
{
    use CreatesPagesTrait;

    private const FORM = 'odiseo_theme_editor_page';

    private const LONG_AGO = '2020-01-01 00:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTranslatedPage('about_us', [
            'en_US' => ['about-us', 'About us', '<p>We make clothes.</p>'],
            'es_ES' => ['nosotros', 'Nosotros', '<p>Hacemos ropa.</p>'],
        ]);
        $this->connection()->executeStatement('UPDATE odiseo_theme_editor_page_translation SET updated_at = ?', [self::LONG_AGO]);
        $this->signInAsAdmin();
    }

    public function testTheMetadataIsSavedPerLanguage(): void
    {
        $this->submit(['[translations][en_US][metaTitle]' => 'Clothes that last', '[translations][en_US][metaDescription]' => 'Designed by us.']);

        $page = $this->page();
        self::assertSame('Clothes that last', $page->getTranslation('en_US')->getMetaTitle());
        self::assertSame('Designed by us.', $page->getTranslation('en_US')->getMetaDescription());
        self::assertNull($page->getTranslation('es_ES')->getMetaTitle());
        self::assertNull($page->getTranslation('es_ES')->getMetaDescription());
    }

    public function testBlankTextsAreStoredAsNothing(): void
    {
        $this->submit(['[translations][en_US][metaTitle]' => '   ', '[translations][en_US][metaDescription]' => '   ']);

        self::assertNull($this->page()->getTranslation('en_US')->getMetaTitle());
        self::assertNull($this->page()->getTranslation('en_US')->getMetaDescription());
    }

    public function testATooLongDescriptionIsRefused(): void
    {
        $this->submit(['[translations][en_US][metaDescription]' => str_repeat('a', 501)], valid: false);

        self::assertAnySelectorTextContains('.invalid-feedback', '500 characters');
        self::assertNull($this->page()->getTranslation('en_US')->getMetaDescription());
    }

    public function testAPageCanBeHiddenFromSearch(): void
    {
        self::assertFalse($this->page()->isHiddenFromSearch());

        $this->submit(['[hiddenFromSearch]' => true]);
        self::assertTrue($this->page()->isHiddenFromSearch());

        $this->submit(['[hiddenFromSearch]' => false]);
        self::assertFalse($this->page()->isHiddenFromSearch());
    }

    public function testANewPageNeedsNoneOfIt(): void
    {
        $crawler = $this->client->request('GET', '/admin/pages/new');
        $this->client->submit($crawler->filter(sprintf('form[name="%s"]', self::FORM))->form([
            self::FORM . '[code]' => 'shipping',
            self::FORM . '[translations][en_US][title]' => 'Shipping',
            self::FORM . '[translations][en_US][slug]' => 'shipping-costs',
            self::FORM . '[translations][es_ES][metaTitle]' => '  ',
        ]));
        self::assertResponseRedirects();

        $page = $this->entityManager()->getRepository(Page::class)->findOneBy(['code' => 'shipping']);
        self::assertInstanceOf(Page::class, $page);
        self::assertFalse($page->isHiddenFromSearch());
        self::assertSame(['en_US'], $page->getTranslations()->getKeys());
    }

    public function testALanguageNeedsMoreThanItsSearchTitle(): void
    {
        $crawler = $this->client->request('GET', sprintf('/admin/pages/%d/edit', $this->page()->getId()));
        $form = $crawler->filter(sprintf('form[name="%s"]', self::FORM))->form([self::FORM . '[translations][fr_FR][metaTitle]' => 'Des vêtements']);
        $this->client->submit($form);

        self::assertResponseIsUnprocessable();
        self::assertAnySelectorTextContains('.invalid-feedback', 'Enter a title.');
    }

    public function testTheDateOfATextIsTheOneOfItsLanguage(): void
    {
        $this->submit(['[translations][en_US][content]' => '<p>We make better clothes.</p>']);

        $page = $this->page();
        self::assertEqualsWithDelta(time(), $page->getTranslation('en_US')->getUpdatedAt()?->getTimestamp(), 60);
        self::assertSame(self::LONG_AGO, $page->getTranslation('es_ES')->getUpdatedAt()?->format('Y-m-d H:i:s'));
    }

    /** @param array<string, string|bool> $values by the name of the field in the form */
    private function submit(array $values, bool $valid = true): void
    {
        $crawler = $this->client->request('GET', sprintf('/admin/pages/%d/edit', $this->page()->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter(sprintf('form[name="%s"]', self::FORM))->form();
        foreach ($values as $name => $value) {
            $field = $form[self::FORM . $name];
            if ($field instanceof ChoiceFormField) {
                $value ? $field->tick() : $field->untick();
            } else {
                self::assertInstanceOf(FormField::class, $field);
                $field->setValue((string) $value);
            }
        }
        $this->client->submit($form);
        $valid ? self::assertResponseRedirects() : self::assertResponseIsUnprocessable();
    }

    private function page(): Page
    {
        $this->entityManager()->clear();
        $page = $this->entityManager()->getRepository(Page::class)->findOneBy(['code' => 'about_us']);
        self::assertInstanceOf(Page::class, $page);

        return $page;
    }
}
