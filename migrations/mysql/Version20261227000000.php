<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sustituciones entre docentes: tabla teacher_substitution (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL o MariaDB.'
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE teacher_substitution (
                id               BINARY(16) NOT NULL,
                academic_year_id BINARY(16) NOT NULL,
                replaced_id      BINARY(16) NOT NULL,
                substitute_id    BINARY(16) NOT NULL,
                started_on       DATE       NOT NULL,
                ended_on         DATE       DEFAULT NULL,
                inherited        JSON       NOT NULL,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
        $this->addSql('CREATE INDEX idx_teacher_substitution_year ON teacher_substitution (academic_year_id)');
        $this->addSql('CREATE INDEX idx_teacher_substitution_replaced ON teacher_substitution (replaced_id)');
        $this->addSql('CREATE INDEX idx_teacher_substitution_substitute ON teacher_substitution (substitute_id)');
        $this->addSql('ALTER TABLE teacher_substitution ADD CONSTRAINT fk_teacher_substitution_year FOREIGN KEY (academic_year_id) REFERENCES academic_year (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE teacher_substitution ADD CONSTRAINT fk_teacher_substitution_replaced FOREIGN KEY (replaced_id) REFERENCES teacher (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE teacher_substitution ADD CONSTRAINT fk_teacher_substitution_substitute FOREIGN KEY (substitute_id) REFERENCES teacher (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL o MariaDB.'
        );

        $this->addSql('DROP TABLE teacher_substitution');
    }
}
