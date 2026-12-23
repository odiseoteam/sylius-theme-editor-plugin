<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Sylius\Bundle\CoreBundle\Doctrine\Migrations\AbstractPostgreSQLMigration;

/** Version20261224120000 for PostgreSQL. */
final class Version20261224120001 extends AbstractPostgreSQLMigration
{
    public function getDescription(): string
    {
        return 'Adds what search engines show of the content pages of the theme editor.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE odiseo_theme_editor_page ADD hidden_from_search BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page ALTER hidden_from_search DROP DEFAULT');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation ADD meta_title VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation ADD meta_description VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation ADD updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation DROP meta_title');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation DROP meta_description');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation DROP updated_at');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page DROP hidden_from_search');
    }
}
