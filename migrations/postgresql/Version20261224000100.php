<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

final class Version20261224000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Los empleados de las empresas pasan a ser de un centro: worker.educational_centre_id, con una copia por centro de los compartidos (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        // Centros en los que está cada empleado: por las empresas a las que pertenece y por los puestos que tutoriza.
        $pairs = $this->connection->fetchAllNumeric(<<<'SQL'
            SELECT cw.worker_id, c.educational_centre_id FROM company_workers cw JOIN company c ON c.id = cw.company_id
            UNION
            SELECT tp.workplace_mentor_id, ay.educational_centre_id FROM training_position tp
                JOIN stay s ON s.id = tp.stay_id JOIN academic_year ay ON ay.id = s.academic_year_id
                WHERE tp.workplace_mentor_id IS NOT NULL
            ORDER BY 1, 2
        SQL);
        $centres = $this->connection->fetchFirstColumn('SELECT id FROM educational_centre');

        $this->addSql('ALTER TABLE worker ADD educational_centre_id UUID DEFAULT NULL');
        $this->addSql('DROP INDEX UNIQ_worker_national_id');

        // El registro original se queda en el primer centro; cada uno de los demás recibe su propia copia.
        $placed = [];
        foreach ($pairs as [$worker, $centre]) {
            if (!isset($placed[$worker])) {
                $placed[$worker] = true;
                $this->addSql('UPDATE worker SET educational_centre_id = CAST(? AS UUID) WHERE id = CAST(? AS UUID)', [$centre, $worker]);

                continue;
            }

            $copy = Uuid::v7()->toRfc4122();
            $this->addSql('INSERT INTO worker (id, educational_centre_id, name_first_name, name_last_name, national_id_number, work_email, work_phone_number) SELECT CAST(? AS UUID), CAST(? AS UUID), name_first_name, name_last_name, national_id_number, work_email, work_phone_number FROM worker WHERE id = CAST(? AS UUID)', [$copy, $centre, $worker]);
            $this->addSql('UPDATE company_workers SET worker_id = CAST(? AS UUID) WHERE worker_id = CAST(? AS UUID) AND company_id IN (SELECT id FROM company WHERE educational_centre_id = CAST(? AS UUID))', [$copy, $worker, $centre]);
            $this->addSql('UPDATE training_position SET workplace_mentor_id = CAST(? AS UUID) WHERE workplace_mentor_id = CAST(? AS UUID) AND stay_id IN (SELECT s.id FROM stay s JOIN academic_year ay ON ay.id = s.academic_year_id WHERE ay.educational_centre_id = CAST(? AS UUID))', [$copy, $worker, $centre]);
        }

        // Los que no están en ninguna empresa ni puesto no aparecen en ninguna pantalla. Con un solo centro son suyos;
        // con varios no se sabe de cuál eran, y asignarlos a uno cualquiera le daría datos personales ajenos.
        if (\count($centres) === 1) {
            $this->addSql('UPDATE worker SET educational_centre_id = CAST(? AS UUID) WHERE educational_centre_id IS NULL', [$centres[0]]);
        }
        $this->addSql('DELETE FROM worker WHERE educational_centre_id IS NULL');

        // Las comprobaciones de claves foráneas pendientes de los UPDATE impedirían el ALTER TABLE en la misma transacción.
        $this->addSql('SET CONSTRAINTS ALL IMMEDIATE');
        $this->addSql('ALTER TABLE worker ALTER educational_centre_id SET NOT NULL');
        $this->addSql('ALTER TABLE worker ALTER educational_centre_id DROP DEFAULT');
        $this->addSql('CREATE UNIQUE INDEX uniq_worker_centre_national_id ON worker (educational_centre_id, national_id_number)');
        $this->addSql('ALTER TABLE worker ADD CONSTRAINT fk_worker_centre FOREIGN KEY (educational_centre_id) REFERENCES educational_centre (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        // Al volver atrás, el documento vuelve a ser único: se conserva un registro de cada persona.
        $kept = [];
        foreach ($this->connection->fetchAllNumeric('SELECT id, national_id_number FROM worker ORDER BY id') as [$id, $nationalId]) {
            $key = mb_strtoupper((string) $nationalId);
            if (!isset($kept[$key])) {
                $kept[$key] = $id;

                continue;
            }
            $this->addSql('UPDATE company_workers SET worker_id = CAST(? AS UUID) WHERE worker_id = CAST(? AS UUID)', [$kept[$key], $id]);
            $this->addSql('UPDATE training_position SET workplace_mentor_id = CAST(? AS UUID) WHERE workplace_mentor_id = CAST(? AS UUID)', [$kept[$key], $id]);
            $this->addSql('DELETE FROM worker WHERE id = CAST(? AS UUID)', [$id]);
        }

        $this->addSql('SET CONSTRAINTS ALL IMMEDIATE');
        $this->addSql('ALTER TABLE worker DROP CONSTRAINT fk_worker_centre');
        $this->addSql('DROP INDEX uniq_worker_centre_national_id');
        $this->addSql('ALTER TABLE worker DROP COLUMN educational_centre_id');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_worker_national_id ON worker (national_id_number)');
    }
}
