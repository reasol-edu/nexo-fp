<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Verificación en dos pasos: columnas de teacher y ajustes security.two_factor* (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql('ALTER TABLE teacher ADD COLUMN totp_secret VARCHAR(128) DEFAULT NULL');
        $this->addSql('ALTER TABLE teacher ADD COLUMN totp_enabled_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE teacher ADD COLUMN backup_codes CLOB DEFAULT NULL');
        // CAST(x'...' AS TEXT): mismo estilo de UUID que el resto de ajustes sembrados.
        $this->addSql("INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value) VALUES
            (CAST(x'1A000000000040008000000000000021' AS TEXT), 'security.two_factor', 'boolean', 'false', 1, 0, 0, NULL, NULL),
            (CAST(x'1A000000000040008000000000000022' AS TEXT), 'security.two_factor_admins', 'boolean', 'false', 1, 0, 0, NULL, NULL)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql("DELETE FROM global_setting_value WHERE definition_id IN (SELECT id FROM setting_definition WHERE key IN ('security.two_factor', 'security.two_factor_admins'))");
        $this->addSql("DELETE FROM setting_definition WHERE key IN ('security.two_factor', 'security.two_factor_admins')");
        $this->addSql('ALTER TABLE teacher DROP COLUMN backup_codes');
        $this->addSql('ALTER TABLE teacher DROP COLUMN totp_enabled_at');
        $this->addSql('ALTER TABLE teacher DROP COLUMN totp_secret');
    }
}
