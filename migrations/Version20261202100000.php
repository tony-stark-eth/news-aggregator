<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember when a fetch of a source was last queued, so the due-source dispatcher does not queue it twice';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE source ADD fetch_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE source DROP fetch_requested_at');
    }
}
