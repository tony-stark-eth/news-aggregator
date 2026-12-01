<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add cache_items table for the scheduler state cache pool';
    }

    public function up(Schema $schema): void
    {
        // Same layout Symfony's DoctrineDbalAdapter creates on its own; IF NOT EXISTS covers that case
        $this->addSql('CREATE TABLE IF NOT EXISTS cache_items (item_id VARCHAR(255) NOT NULL, item_data BYTEA NOT NULL, item_lifetime INT DEFAULT NULL, item_time INT NOT NULL, PRIMARY KEY (item_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS cache_items');
    }
}
