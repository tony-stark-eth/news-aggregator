<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the embedding model per article, existing vectors come from the old nvidia model';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article ADD embedding_model VARCHAR(100) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_article_embedding_model ON article (embedding_model)');
        $this->addSql("UPDATE article SET embedding_model = 'nvidia/llama-nemotron-embed-vl-1b-v2:free' WHERE embedding IS NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_article_embedding_model');
        $this->addSql('ALTER TABLE article DROP embedding_model');
    }
}
