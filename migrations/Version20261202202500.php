<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202202500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les identifiants Open Library et les métadonnées bibliographiques facultatives.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL requis.');
        $this->addSql('ALTER TABLE catalog_work ADD open_library_id VARCHAR(16) DEFAULT NULL, ADD UNIQUE INDEX uniq_work_ol_id (open_library_id)');
        $this->addSql('ALTER TABLE contributor ADD open_library_id VARCHAR(16) DEFAULT NULL, ADD UNIQUE INDEX uniq_contributor_ol_id (open_library_id)');
        $this->addSql('ALTER TABLE edition ADD open_library_id VARCHAR(16) DEFAULT NULL, ADD publication_date_label VARCHAR(100) DEFAULT NULL, ADD language VARCHAR(3) DEFAULT NULL, ADD description LONGTEXT DEFAULT NULL, ADD UNIQUE INDEX uniq_edition_ol_id (open_library_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'MySQL requis.');
        $this->addSql('ALTER TABLE edition DROP INDEX uniq_edition_ol_id, DROP open_library_id, DROP publication_date_label, DROP language, DROP description');
        $this->addSql('ALTER TABLE contributor DROP INDEX uniq_contributor_ol_id, DROP open_library_id');
        $this->addSql('ALTER TABLE catalog_work DROP INDEX uniq_work_ol_id, DROP open_library_id');
    }
}
