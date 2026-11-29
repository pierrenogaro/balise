<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128130416 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // « IF EXISTS » : sur une base VIERGE, la table daily_report n'existe pas encore à ce stade (elle est créée
        // plus tard par Version20261128140000, qui lui donne directement le bon nom d'index). Sans ça, une
        // nouvelle installation (la production) plantait ici. Sur une base ancienne, l'index est bien renommé.
        $this->addSql('ALTER INDEX IF EXISTS idx_daily_report_user RENAME TO IDX_45114028A76ED395');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER INDEX IF EXISTS idx_45114028a76ed395 RENAME TO idx_daily_report_user');
    }
}
