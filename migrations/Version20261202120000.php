<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Written by hand: doctrine:migrations:diff does not know the vector type of article.embedding.
 */
final class Version20261202120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember when a backfill queued an embedding or sentiment job, so it is not queued twice';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article ADD embedding_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE article ADD sentiment_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article DROP embedding_requested_at');
        $this->addSql('ALTER TABLE article DROP sentiment_requested_at');
    }
}
