<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Console;

use Doctrine\DBAL\Connection;
use Odiseo\SyliusThemeEditorPlugin\Layout\DbalLayoutProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** POC only: the plugin would ship a Doctrine entity and a migration. */
#[AsCommand(name: 'odiseo:theme-editor:create-schema', description: 'Creates or updates the table that stores the shop layout')]
final class CreateSchemaCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->connection->executeStatement('CREATE TABLE IF NOT EXISTS ' . DbalLayoutProvider::TABLE . ' (
            id INT AUTO_INCREMENT NOT NULL,
            stage VARCHAR(16) NOT NULL,
            hook_name VARCHAR(255) NOT NULL,
            name VARCHAR(128) NOT NULL,
            type VARCHAR(64) DEFAULT NULL,
            priority INT DEFAULT NULL,
            disabled TINYINT(1) DEFAULT 0 NOT NULL,
            settings JSON DEFAULT NULL,
            props JSON DEFAULT NULL,
            blocks JSON DEFAULT NULL,
            UNIQUE INDEX odiseo_theme_editor_section_unique (stage, hook_name, name),
            PRIMARY KEY (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $columns = $this->connection->createSchemaManager()->listTableColumns(DbalLayoutProvider::TABLE);
        if (!isset($columns['blocks'])) {
            $this->connection->executeStatement('ALTER TABLE ' . DbalLayoutProvider::TABLE . ' ADD blocks JSON DEFAULT NULL');
        }

        $output->writeln('Table ' . DbalLayoutProvider::TABLE . ' is ready.');

        return Command::SUCCESS;
    }
}
