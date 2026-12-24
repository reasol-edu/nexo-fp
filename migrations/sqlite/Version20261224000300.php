<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suscripción al calendario de estancias: tabla calendar_feed (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE calendar_feed (
                id                    CHAR(36)    NOT NULL,
                teacher_id            CHAR(36)    NOT NULL,
                educational_centre_id CHAR(36)    NOT NULL,
                token_hash            VARCHAR(64) NOT NULL,
                created_at            DATETIME    NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_calendar_feed_teacher FOREIGN KEY (teacher_id) REFERENCES teacher (id) ON DELETE CASCADE,
                CONSTRAINT fk_calendar_feed_centre FOREIGN KEY (educational_centre_id) REFERENCES educational_centre (id) ON DELETE CASCADE
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_calendar_feed_token ON calendar_feed (token_hash)');
        $this->addSql('CREATE UNIQUE INDEX uniq_calendar_feed_teacher_centre ON calendar_feed (teacher_id, educational_centre_id)');
        $this->addSql('CREATE INDEX IDX_71D6C7FF61F9EE23 ON calendar_feed (educational_centre_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql('DROP TABLE calendar_feed');
    }
}
