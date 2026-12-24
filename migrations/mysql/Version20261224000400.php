<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Verificación en dos pasos: columnas de teacher y ajustes security.two_factor* (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL o MariaDB.'
        );

        $this->addSql('ALTER TABLE teacher ADD totp_secret VARCHAR(128) DEFAULT NULL, ADD totp_enabled_at DATETIME DEFAULT NULL, ADD backup_codes JSON DEFAULT NULL');
        $this->addSql("INSERT INTO setting_definition (id, `key`, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value) VALUES
                (UNHEX(REPLACE(UUID(), '-', '')), 'security.two_factor', 'boolean', 'false', 1, 0, 0, NULL, NULL),
                (UNHEX(REPLACE(UUID(), '-', '')), 'security.two_factor_admins', 'boolean', 'false', 1, 0, 0, NULL, NULL)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL o MariaDB.'
        );

        $this->addSql("DELETE FROM global_setting_value WHERE definition_id IN (SELECT id FROM setting_definition WHERE `key` IN ('security.two_factor', 'security.two_factor_admins'))");
        $this->addSql("DELETE FROM setting_definition WHERE `key` IN ('security.two_factor', 'security.two_factor_admins')");
        $this->addSql('ALTER TABLE teacher DROP COLUMN totp_secret, DROP COLUMN totp_enabled_at, DROP COLUMN backup_codes');
    }
}
