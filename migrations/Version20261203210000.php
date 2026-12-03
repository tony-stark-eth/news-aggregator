<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fever key of API tokens issued for reader apps';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_token ADD fever_key VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_api_token_fever_key ON api_token (fever_key)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_api_token_fever_key');
        $this->addSql('ALTER TABLE api_token DROP fever_key');
    }
}
