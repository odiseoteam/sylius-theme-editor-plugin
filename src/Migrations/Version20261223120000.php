<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Sylius\Bundle\CoreBundle\Doctrine\Migrations\AbstractMigration;

/** MySQL/MariaDB. */
final class Version20261223120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Creates the version history table of the theme editor.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE odiseo_theme_editor_version (scope VARCHAR(191) NOT NULL, version INT NOT NULL, published_at DATETIME DEFAULT NULL, author VARCHAR(255) DEFAULT NULL, zones JSON NOT NULL, documents JSON NOT NULL, PRIMARY KEY(scope, version)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE odiseo_theme_editor_version');
    }
}
