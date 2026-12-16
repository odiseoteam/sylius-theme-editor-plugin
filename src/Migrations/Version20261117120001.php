<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Sylius\Bundle\CoreBundle\Doctrine\Migrations\AbstractPostgreSQLMigration;

/** Version20261117120000 for PostgreSQL. */
final class Version20261117120001 extends AbstractPostgreSQLMigration
{
    public function getDescription(): string
    {
        return 'Creates the layout and content page tables of the theme editor.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE odiseo_theme_editor_layout (scope VARCHAR(191) NOT NULL, zone VARCHAR(191) NOT NULL, stage VARCHAR(16) NOT NULL, document JSON NOT NULL, PRIMARY KEY(scope, zone, stage))');
        $this->addSql('CREATE SEQUENCE odiseo_theme_editor_page_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE odiseo_theme_editor_page (id INT NOT NULL, code VARCHAR(255) NOT NULL, enabled BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B1071A4477153098 ON odiseo_theme_editor_page (code)');
        $this->addSql('CREATE SEQUENCE odiseo_theme_editor_page_translation_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE odiseo_theme_editor_page_translation (id INT NOT NULL, translatable_id INT NOT NULL, title VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL, content TEXT DEFAULT NULL, locale VARCHAR(255) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_282B28F62C2AC5D3 ON odiseo_theme_editor_page_translation (translatable_id)');
        $this->addSql('CREATE UNIQUE INDEX odiseo_theme_editor_page_slug_uniq ON odiseo_theme_editor_page_translation (locale, slug)');
        $this->addSql('CREATE UNIQUE INDEX odiseo_theme_editor_page_translation_uniq_trans ON odiseo_theme_editor_page_translation (translatable_id, locale)');
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation ADD CONSTRAINT FK_282B28F62C2AC5D3 FOREIGN KEY (translatable_id) REFERENCES odiseo_theme_editor_page (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE odiseo_theme_editor_page_translation');
        $this->addSql('DROP SEQUENCE odiseo_theme_editor_page_translation_id_seq');
        $this->addSql('DROP TABLE odiseo_theme_editor_page');
        $this->addSql('DROP SEQUENCE odiseo_theme_editor_page_id_seq');
        $this->addSql('DROP TABLE odiseo_theme_editor_layout');
    }
}
