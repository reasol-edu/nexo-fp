<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CalendarFeedRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * La suscripción de un docente al calendario de estancias de un centro. Las aplicaciones de calendario entran sin sesión:
 * el secreto de la dirección es la única credencial, así que solo se guarda su hash y generar otra anula la anterior.
 */
#[ORM\Entity(repositoryClass: CalendarFeedRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_calendar_feed_token', columns: ['token_hash'])]
#[ORM\UniqueConstraint(name: 'uniq_calendar_feed_teacher_centre', columns: ['teacher_id', 'educational_centre_id'])]
class CalendarFeed
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $teacher;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private EducationalCentre $educationalCentre;

    #[ORM\Column(length: 64)]
    private string $tokenHash = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Teacher $teacher, EducationalCentre $educationalCentre)
    {
        $this->teacher           = $teacher;
        $this->educationalCentre = $educationalCentre;
    }

    /** Crea un secreto nuevo y lo devuelve: es la única ocasión de verlo. El anterior deja de servir. */
    public function renewToken(\DateTimeImmutable $now): string
    {
        $token           = bin2hex(random_bytes(24));
        $this->tokenHash = self::hash($token);
        $this->createdAt = $now;

        return $token;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTeacher(): Teacher
    {
        return $this->teacher;
    }

    public function getEducationalCentre(): EducationalCentre
    {
        return $this->educationalCentre;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
