<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Multi-fournisseurs d'IA : la clé « Anthropic » devient « clé d'IA » (renommée, sans perte) + fournisseur + modèle. */
final class Version20261128120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Profile: anthropic_api_key_enc -> ai_api_key_enc, ajout ai_provider et ai_model';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE profile RENAME COLUMN anthropic_api_key_enc TO ai_api_key_enc');
        $this->addSql("ALTER TABLE profile ADD ai_provider VARCHAR(32) DEFAULT 'anthropic' NOT NULL");
        $this->addSql('ALTER TABLE profile ADD ai_model VARCHAR(80) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE profile DROP ai_model');
        $this->addSql('ALTER TABLE profile DROP ai_provider');
        $this->addSql('ALTER TABLE profile RENAME COLUMN ai_api_key_enc TO anthropic_api_key_enc');
    }
}
