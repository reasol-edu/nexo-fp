<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000500 extends AbstractMigration
{
    private const string KEYS = "'reports.header', 'reports.header_logos', 'reports.footer', 'reports.logo', 'reports.logo_administration'";

    public function getDescription(): string
    {
        return 'Encabezado, pie y logotipos de los informes: tabla setting_image y ajustes reports.* (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        // Las columnas `value` siguen declaradas VARCHAR(255): SQLite no aplica ese límite y cambiarlas obligaría a rehacer las tablas.
        $this->addSql(<<<'SQL'
            CREATE TABLE setting_image (
                hash      VARCHAR(64) NOT NULL,
                content   BLOB        NOT NULL,
                mime_type VARCHAR(20) NOT NULL,
                PRIMARY KEY (hash)
            )
        SQL);
        // CAST(x'...' AS TEXT): mismo estilo de UUID que el resto de ajustes sembrados.
        $this->addSql("INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value) VALUES
            (CAST(x'1A000000000040008000000000000023' AS TEXT), 'reports.header', 'layout', '', 1, 1, 0, NULL, 60000),
            (CAST(x'1A000000000040008000000000000024' AS TEXT), 'reports.header_logos', 'layout', '', 1, 1, 0, NULL, 60000),
            (CAST(x'1A000000000040008000000000000025' AS TEXT), 'reports.footer', 'layout', '', 1, 1, 0, NULL, 60000),
            (CAST(x'1A000000000040008000000000000026' AS TEXT), 'reports.logo', 'image', '', 1, 1, 0, NULL, NULL),
            (CAST(x'1A000000000040008000000000000027' AS TEXT), 'reports.logo_administration', 'image', '', 1, 1, 0, NULL, NULL)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        foreach (['global_setting_value', 'centre_setting_value'] as $table) {
            $this->addSql("DELETE FROM $table WHERE definition_id IN (SELECT id FROM setting_definition WHERE key IN (" . self::KEYS . '))');
        }
        $this->addSql('DELETE FROM setting_definition WHERE key IN (' . self::KEYS . ')');
        $this->addSql('DROP TABLE setting_image');
    }
}
