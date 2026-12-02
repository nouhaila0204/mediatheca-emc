<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202165332 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée le schéma initial du réseau Mediatheca sur MySQL 8.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof MySQLPlatform, 'Cette migration cible MySQL.');

        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, display_name VARCHAR(150) NOT NULL, password VARCHAR(255) NOT NULL, roles JSON NOT NULL, UNIQUE INDEX UNIQ_88BDF3E9E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE catalog_copy (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, barcode VARCHAR(64) NOT NULL, edition_id INT NOT NULL, library_id INT NOT NULL, UNIQUE INDEX UNIQ_380F0BF497AE0266 (barcode), INDEX idx_copy_edition_status_library (edition_id, status, library_id), INDEX IDX_380F0BF474281A5E (edition_id), INDEX IDX_380F0BF4FE2541D7 (library_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE catalog_work (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, document_type VARCHAR(20) NOT NULL, INDEX idx_work_title (title), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contributor (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy_transfer (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, sent_at DATETIME DEFAULT NULL, received_at DATETIME DEFAULT NULL, requested_at DATETIME NOT NULL, copy_id INT NOT NULL, origin_library_id INT NOT NULL, destination_library_id INT NOT NULL, requested_by_id INT NOT NULL, reservation_id INT DEFAULT NULL, INDEX idx_transfer_copy_status (copy_id, status), INDEX idx_transfer_destination_status (destination_library_id, status), INDEX IDX_9A080DC4A8752772 (copy_id), INDEX IDX_9A080DC447FE1B9A (origin_library_id), INDEX IDX_9A080DC4A31CDA65 (destination_library_id), INDEX IDX_9A080DC44DA1E751 (requested_by_id), INDEX IDX_9A080DC4B83297E7 (reservation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, isbn VARCHAR(13) DEFAULT NULL, publisher VARCHAR(150) DEFAULT NULL, publication_year INT DEFAULT NULL, cover_url VARCHAR(2048) DEFAULT NULL, work_id INT NOT NULL, UNIQUE INDEX UNIQ_A891181FCC1CF4E6 (isbn), INDEX IDX_A891181FBB3453DB (work_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(20) NOT NULL, edition_id INT NOT NULL, contributor_id INT NOT NULL, UNIQUE INDEX uniq_edition_contribution (edition_id, contributor_id, role), INDEX IDX_8B1BF0E074281A5E (edition_id), INDEX IDX_8B1BF0E07A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE library (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(32) NOT NULL, name VARCHAR(150) NOT NULL, address VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_A18098BC77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan (id INT AUTO_INCREMENT NOT NULL, due_at DATETIME NOT NULL, closed_at DATETIME DEFAULT NULL, status VARCHAR(20) NOT NULL, renewal_count INT NOT NULL, borrowed_at DATETIME NOT NULL, return_library_id INT DEFAULT NULL, copy_id INT NOT NULL, subscription_id INT NOT NULL, checkout_library_id INT NOT NULL, INDEX idx_loan_copy_status (copy_id, status), INDEX idx_loan_status_due (status, due_at), INDEX IDX_C5D30D0335B1EBE5 (return_library_id), INDEX IDX_C5D30D03A8752772 (copy_id), INDEX IDX_C5D30D039A1887DC (subscription_id), INDEX IDX_C5D30D0345779CCC (checkout_library_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE penalty (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, type VARCHAR(20) NOT NULL, amount NUMERIC(10, 2) NOT NULL, created_at DATETIME NOT NULL, loan_id INT NOT NULL, UNIQUE INDEX uniq_penalty_loan_type (loan_id, type), INDEX IDX_AFE28FD8CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, ready_at DATETIME DEFAULT NULL, expires_at DATETIME DEFAULT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, assigned_copy_id INT DEFAULT NULL, edition_id INT NOT NULL, member_id INT NOT NULL, pickup_library_id INT NOT NULL, INDEX idx_reservation_fifo (edition_id, status, created_at, id), INDEX idx_reservation_expiration (status, expires_at), INDEX idx_reservation_member_status (member_id, status), INDEX IDX_42C84955A2ED9FFD (assigned_copy_id), INDEX IDX_42C8495574281A5E (edition_id), INDEX IDX_42C849557597D3FE (member_id), INDEX IDX_42C84955ACBF69E9 (pickup_library_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription (id INT AUTO_INCREMENT NOT NULL, ends_at DATETIME NOT NULL, max_concurrent_loans INT NOT NULL, loan_duration_days INT NOT NULL, starts_at DATETIME NOT NULL, member_id INT NOT NULL, plan_id INT NOT NULL, INDEX idx_subscription_member_validity (member_id, starts_at, ends_at), INDEX IDX_A3C664D37597D3FE (member_id), INDEX IDX_A3C664D3E899029B (plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription_plan (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, max_concurrent_loans INT NOT NULL, loan_duration_days INT NOT NULL, validity_days INT NOT NULL, UNIQUE INDEX UNIQ_EA664B635E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work_contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(20) NOT NULL, work_id INT NOT NULL, contributor_id INT NOT NULL, UNIQUE INDEX uniq_work_contribution (work_id, contributor_id, role), INDEX IDX_E8474CFFBB3453DB (work_id), INDEX IDX_E8474CFF7A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE catalog_copy ADD CONSTRAINT FK_380F0BF474281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE catalog_copy ADD CONSTRAINT FK_380F0BF4FE2541D7 FOREIGN KEY (library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy_transfer ADD CONSTRAINT FK_9A080DC4A8752772 FOREIGN KEY (copy_id) REFERENCES catalog_copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy_transfer ADD CONSTRAINT FK_9A080DC447FE1B9A FOREIGN KEY (origin_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy_transfer ADD CONSTRAINT FK_9A080DC4A31CDA65 FOREIGN KEY (destination_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy_transfer ADD CONSTRAINT FK_9A080DC44DA1E751 FOREIGN KEY (requested_by_id) REFERENCES app_user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy_transfer ADD CONSTRAINT FK_9A080DC4B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES catalog_work (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E074281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition_contribution ADD CONSTRAINT FK_8B1BF0E07A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D0335B1EBE5 FOREIGN KEY (return_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES catalog_copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D039A1887DC FOREIGN KEY (subscription_id) REFERENCES subscription (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D0345779CCC FOREIGN KEY (checkout_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD8CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955A2ED9FFD FOREIGN KEY (assigned_copy_id) REFERENCES catalog_copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849557597D3FE FOREIGN KEY (member_id) REFERENCES app_user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955ACBF69E9 FOREIGN KEY (pickup_library_id) REFERENCES library (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D37597D3FE FOREIGN KEY (member_id) REFERENCES app_user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D3E899029B FOREIGN KEY (plan_id) REFERENCES subscription_plan (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE work_contribution ADD CONSTRAINT FK_E8474CFFBB3453DB FOREIGN KEY (work_id) REFERENCES catalog_work (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE work_contribution ADD CONSTRAINT FK_E8474CFF7A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id) ON DELETE RESTRICT');

        $this->addSql('ALTER TABLE subscription_plan ADD CONSTRAINT chk_plan_terms CHECK (max_concurrent_loans > 0 AND loan_duration_days > 0 AND validity_days > 0)');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT chk_subscription_terms CHECK (ends_at > starts_at AND max_concurrent_loans > 0 AND loan_duration_days > 0)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT chk_loan_dates CHECK (due_at > borrowed_at AND renewal_count >= 0 AND (closed_at IS NULL OR closed_at >= borrowed_at))');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT chk_reservation_hold CHECK ((ready_at IS NULL AND expires_at IS NULL) OR (ready_at IS NOT NULL AND expires_at IS NOT NULL AND ready_at >= created_at AND expires_at = DATE_ADD(ready_at, INTERVAL 72 HOUR)))');
        $this->addSql('ALTER TABLE copy_transfer ADD CONSTRAINT chk_transfer_dates CHECK ((sent_at IS NULL OR sent_at >= requested_at) AND (received_at IS NULL OR (sent_at IS NOT NULL AND received_at >= sent_at)))');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT chk_penalty_amount CHECK (amount > 0)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof MySQLPlatform, 'Cette migration cible MySQL.');

        $this->addSql('ALTER TABLE catalog_copy DROP FOREIGN KEY FK_380F0BF474281A5E');
        $this->addSql('ALTER TABLE catalog_copy DROP FOREIGN KEY FK_380F0BF4FE2541D7');
        $this->addSql('ALTER TABLE copy_transfer DROP FOREIGN KEY FK_9A080DC4A8752772');
        $this->addSql('ALTER TABLE copy_transfer DROP FOREIGN KEY FK_9A080DC447FE1B9A');
        $this->addSql('ALTER TABLE copy_transfer DROP FOREIGN KEY FK_9A080DC4A31CDA65');
        $this->addSql('ALTER TABLE copy_transfer DROP FOREIGN KEY FK_9A080DC44DA1E751');
        $this->addSql('ALTER TABLE copy_transfer DROP FOREIGN KEY FK_9A080DC4B83297E7');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE edition_contribution DROP FOREIGN KEY FK_8B1BF0E074281A5E');
        $this->addSql('ALTER TABLE edition_contribution DROP FOREIGN KEY FK_8B1BF0E07A19A357');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D0335B1EBE5');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D039A1887DC');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D0345779CCC');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD8CE73868F');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955A2ED9FFD');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495574281A5E');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849557597D3FE');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955ACBF69E9');
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D37597D3FE');
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D3E899029B');
        $this->addSql('ALTER TABLE work_contribution DROP FOREIGN KEY FK_E8474CFFBB3453DB');
        $this->addSql('ALTER TABLE work_contribution DROP FOREIGN KEY FK_E8474CFF7A19A357');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE catalog_copy');
        $this->addSql('DROP TABLE catalog_work');
        $this->addSql('DROP TABLE contributor');
        $this->addSql('DROP TABLE copy_transfer');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE edition_contribution');
        $this->addSql('DROP TABLE library');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE penalty');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE subscription');
        $this->addSql('DROP TABLE subscription_plan');
        $this->addSql('DROP TABLE work_contribution');
        $this->addSql('DROP TABLE messenger_messages');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
