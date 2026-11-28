<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hlásenia problémov s hríbikmi (mushroom_report)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE mushroom_report (
                id INT AUTO_INCREMENT NOT NULL,
                mushroom_id INT NOT NULL,
                duplicate_of_id INT DEFAULT NULL,
                type VARCHAR(32) NOT NULL,
                text LONGTEXT DEFAULT NULL,
                email VARCHAR(255) DEFAULT NULL,
                status VARCHAR(16) NOT NULL,
                admin_note LONGTEXT DEFAULT NULL,
                source VARCHAR(16) NOT NULL,
                ip_hash VARCHAR(64) DEFAULT NULL,
                created_at DATETIME NOT NULL,
                resolved_at DATETIME DEFAULT NULL,
                INDEX IDX_C0A9E335E3FCCFFC (mushroom_id),
                INDEX IDX_C0A9E3352CC33300 (duplicate_of_id),
                INDEX idx_mushroom_report_status (status),
                INDEX idx_mushroom_report_dedup (mushroom_id, ip_hash, created_at),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql('ALTER TABLE mushroom_report ADD CONSTRAINT FK_MUSHROOM_REPORT_MUSHROOM FOREIGN KEY (mushroom_id) REFERENCES mushroom (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE mushroom_report ADD CONSTRAINT FK_MUSHROOM_REPORT_DUPLICATE FOREIGN KEY (duplicate_of_id) REFERENCES mushroom (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mushroom_report');
    }
}
