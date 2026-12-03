<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Written by hand, like the other story migrations: article.embedding is a vector column, which makes
 * doctrine:migrations:diff fail. app:cluster-articles fills the column for existing stories.
 */
final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Story clusters: story_cluster.lifted_at (a new source moves the story up)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE story_cluster ADD lifted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE story_cluster DROP lifted_at');
    }
}
