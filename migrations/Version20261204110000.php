<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Written by hand, like the other story migrations: article.embedding is a vector column, which makes
 * doctrine:migrations:diff fail.
 */
final class Version20261204110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Story clusters: story_cluster.coverage_runs (AI coverage comparisons stored, at most 3 per story)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE story_cluster ADD coverage_runs SMALLINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE story_cluster DROP coverage_runs');
    }
}
