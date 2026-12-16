<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Sylius\Bundle\CoreBundle\Doctrine\Migrations\AbstractMigration;

/** MySQL/MariaDB. */
final class Version20261117120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Creates the layout and content page tables of the theme editor.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE odiseo_theme_editor_layout (scope VARCHAR(191) NOT NULL, zone VARCHAR(191) NOT NULL, stage VARCHAR(16) NOT NULL, document JSON NOT NULL, PRIMARY KEY(scope, zone, stage)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE odiseo_theme_editor_page (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(255) NOT NULL, enabled TINYINT(1) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_B1071A4477153098 (code), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE odiseo_theme_editor_page_translation (id INT AUTO_INCREMENT NOT NULL, translatable_id INT NOT NULL, title VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL, content LONGTEXT DEFAULT NULL, locale VARCHAR(255) NOT NULL, INDEX IDX_282B28F62C2AC5D3 (translatable_id), UNIQUE INDEX odiseo_theme_editor_page_slug_uniq (locale, slug), UNIQUE INDEX odiseo_theme_editor_page_translation_uniq_trans (translatable_id, locale), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE odiseo_theme_editor_page_translation ADD CONSTRAINT FK_282B28F62C2AC5D3 FOREIGN KEY (translatable_id) REFERENCES odiseo_theme_editor_page (id) ON DELETE CASCADE
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE odiseo_theme_editor_page_translation DROP FOREIGN KEY FK_282B28F62C2AC5D3');
        $this->addSql('DROP TABLE odiseo_theme_editor_page_translation');
        $this->addSql('DROP TABLE odiseo_theme_editor_page');
        $this->addSql('DROP TABLE odiseo_theme_editor_layout');
    }
}
