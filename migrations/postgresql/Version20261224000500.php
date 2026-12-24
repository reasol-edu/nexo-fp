<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000500 extends AbstractMigration
{
    private const string KEYS = "'reports.header', 'reports.header_logos', 'reports.footer', 'reports.logo', 'reports.logo_administration'";

    public function getDescription(): string
    {
        return 'Encabezado, pie y logotipos de los informes: tabla setting_image, valores de ajustes sin límite de 255 caracteres y ajustes reports.* (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        $this->addSql('ALTER TABLE global_setting_value ALTER COLUMN value TYPE TEXT');
        $this->addSql('ALTER TABLE centre_setting_value ALTER COLUMN value TYPE TEXT');
        $this->addSql(<<<'SQL'
            CREATE TABLE setting_image (
                hash      VARCHAR(64) NOT NULL,
                content   BYTEA       NOT NULL,
                mime_type VARCHAR(20) NOT NULL,
                PRIMARY KEY (hash)
            )
        SQL);
        $this->addSql("INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value) VALUES
                (gen_random_uuid(), 'reports.header', 'layout', '', TRUE, TRUE, FALSE, NULL, 60000),
                (gen_random_uuid(), 'reports.header_logos', 'layout', '', TRUE, TRUE, FALSE, NULL, 60000),
                (gen_random_uuid(), 'reports.footer', 'layout', '', TRUE, TRUE, FALSE, NULL, 60000),
                (gen_random_uuid(), 'reports.logo', 'image', '', TRUE, TRUE, FALSE, NULL, NULL),
                (gen_random_uuid(), 'reports.logo_administration', 'image', '', TRUE, TRUE, FALSE, NULL, NULL)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        foreach (['global_setting_value', 'centre_setting_value'] as $table) {
            $this->addSql("DELETE FROM $table WHERE definition_id IN (SELECT id FROM setting_definition WHERE key IN (" . self::KEYS . '))');
            $this->addSql("ALTER TABLE $table ALTER COLUMN value TYPE VARCHAR(255)");
        }
        $this->addSql('DELETE FROM setting_definition WHERE key IN (' . self::KEYS . ')');
        $this->addSql('DROP TABLE setting_image');
    }
}
