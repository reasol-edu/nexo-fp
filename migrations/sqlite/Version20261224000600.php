<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajuste display.theme (tema claro u oscuro) y ajustes de elegir entre opciones: setting_definition.choices (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql('ALTER TABLE setting_definition ADD COLUMN choices VARCHAR(255) DEFAULT NULL');
        // CAST(x'...' AS TEXT): mismo estilo de UUID que el resto de ajustes sembrados.
        $this->addSql("INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value, choices) VALUES
            (CAST(x'1A000000000040008000000000000028' AS TEXT), 'display.theme', 'choice', 'system', 1, 0, 1, NULL, NULL, 'system,light,dark')
        ");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        foreach (['global_setting_value', 'teacher_setting_value'] as $table) {
            $this->addSql("DELETE FROM $table WHERE definition_id IN (SELECT id FROM setting_definition WHERE key = 'display.theme')");
        }
        $this->addSql("DELETE FROM setting_definition WHERE key = 'display.theme'");
        $this->addSql('ALTER TABLE setting_definition DROP COLUMN choices');
    }
}
