<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000500 extends AbstractMigration
{
    private const string KEYS = "'reports.header', 'reports.header_logos', 'reports.footer', 'reports.logo', 'reports.logo_administration'";

    public function getDescription(): string
    {
        return 'Encabezado, pie y logotipos de los informes: tabla setting_image, valores de ajustes sin límite de 255 caracteres y ajustes reports.* (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL o MariaDB.'
        );

        $this->addSql('ALTER TABLE global_setting_value MODIFY value LONGTEXT NOT NULL');
        $this->addSql('ALTER TABLE centre_setting_value MODIFY value LONGTEXT NOT NULL');
        $this->addSql(<<<'SQL'
            CREATE TABLE setting_image (
                hash      VARCHAR(64) NOT NULL,
                content   LONGBLOB    NOT NULL,
                mime_type VARCHAR(20) NOT NULL,
                PRIMARY KEY (hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
        $this->addSql("INSERT INTO setting_definition (id, `key`, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value) VALUES
                (UNHEX(REPLACE(UUID(), '-', '')), 'reports.header', 'layout', '', 1, 1, 0, NULL, 60000),
                (UNHEX(REPLACE(UUID(), '-', '')), 'reports.header_logos', 'layout', '', 1, 1, 0, NULL, 60000),
                (UNHEX(REPLACE(UUID(), '-', '')), 'reports.footer', 'layout', '', 1, 1, 0, NULL, 60000),
                (UNHEX(REPLACE(UUID(), '-', '')), 'reports.logo', 'image', '', 1, 1, 0, NULL, NULL),
                (UNHEX(REPLACE(UUID(), '-', '')), 'reports.logo_administration', 'image', '', 1, 1, 0, NULL, NULL)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL o MariaDB.'
        );

        foreach (['global_setting_value', 'centre_setting_value'] as $table) {
            $this->addSql("DELETE FROM $table WHERE definition_id IN (SELECT id FROM setting_definition WHERE `key` IN (" . self::KEYS . '))');
            $this->addSql("ALTER TABLE $table MODIFY value VARCHAR(255) NOT NULL");
        }
        $this->addSql('DELETE FROM setting_definition WHERE `key` IN (' . self::KEYS . ')');
        $this->addSql('DROP TABLE setting_image');
    }
}
