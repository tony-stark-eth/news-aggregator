<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Count failed full-text fetches per source and remember when full text switched off by itself';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE source ADD full_text_failure_streak SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE source ADD full_text_disabled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE source DROP full_text_failure_streak');
        $this->addSql('ALTER TABLE source DROP full_text_disabled_at');
    }
}
