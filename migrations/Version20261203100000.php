<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember when an article\'s enrichment completed, for the throughput on the pipeline page';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article ADD enriched_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_article_enriched_at ON article (enriched_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_article_enriched_at');
        $this->addSql('ALTER TABLE article DROP enriched_at');
    }
}
