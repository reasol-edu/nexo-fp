<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suscripción al calendario de estancias: tabla calendar_feed (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE calendar_feed (
                id                    UUID        NOT NULL,
                teacher_id            UUID        NOT NULL,
                educational_centre_id UUID        NOT NULL,
                token_hash            VARCHAR(64) NOT NULL,
                created_at            TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_calendar_feed_token ON calendar_feed (token_hash)');
        $this->addSql('CREATE UNIQUE INDEX uniq_calendar_feed_teacher_centre ON calendar_feed (teacher_id, educational_centre_id)');
        $this->addSql('CREATE INDEX IDX_71D6C7FF61F9EE23 ON calendar_feed (educational_centre_id)');
        $this->addSql('ALTER TABLE calendar_feed ADD CONSTRAINT fk_calendar_feed_teacher FOREIGN KEY (teacher_id) REFERENCES teacher (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE calendar_feed ADD CONSTRAINT fk_calendar_feed_centre FOREIGN KEY (educational_centre_id) REFERENCES educational_centre (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        $this->addSql('DROP TABLE calendar_feed');
    }
}
