<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TeacherSubstitutionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Un docente sustituye a otro en un curso hasta que se da por terminada. Guarda qué recibió el sustituto/a para poder
 * devolverlo al terminar (ver {@see \App\Service\TeacherReplacement}).
 */
#[ORM\Entity(repositoryClass: TeacherSubstitutionRepository::class)]
#[ORM\Index(name: 'idx_teacher_substitution_year', columns: ['academic_year_id'])]
#[ORM\Index(name: 'idx_teacher_substitution_replaced', columns: ['replaced_id'])]
#[ORM\Index(name: 'idx_teacher_substitution_substitute', columns: ['substitute_id'])]
class TeacherSubstitution
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private AcademicYear $academicYear;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $replaced;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $substitute;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startedOn;

    /** Día en que se dio por terminada (null: sigue en curso). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedOn = null;

    /**
     * Lo que recibió el sustituto/a, por clave («tutor:<grupo>», «position:<puesto>»…). En las horas dualizadas, cuántas
     * recibió (`received`) y cuántas tenía por su cuenta (`own`); en lo demás, nada.
     *
     * @var array<string, array{own?: int, received?: int}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $inherited;

    /** @param array<string, array{own?: int, received?: int}> $inherited */
    public function __construct(
        AcademicYear $academicYear,
        Teacher $replaced,
        Teacher $substitute,
        \DateTimeImmutable $startedOn,
        array $inherited = [],
    ) {
        $this->academicYear = $academicYear;
        $this->replaced     = $replaced;
        $this->substitute   = $substitute;
        $this->startedOn    = $startedOn->setTime(0, 0);
        $this->inherited    = $inherited;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAcademicYear(): AcademicYear
    {
        return $this->academicYear;
    }

    public function getReplaced(): Teacher
    {
        return $this->replaced;
    }

    public function getSubstitute(): Teacher
    {
        return $this->substitute;
    }

    public function getStartedOn(): \DateTimeImmutable
    {
        return $this->startedOn;
    }

    public function getEndedOn(): ?\DateTimeImmutable
    {
        return $this->endedOn;
    }

    public function isOpen(): bool
    {
        return $this->endedOn === null;
    }

    public function end(\DateTimeImmutable $day): static
    {
        $this->endedOn = $day->setTime(0, 0);

        return $this;
    }

    /** @return array<string, array{own?: int, received?: int}> */
    public function getInherited(): array
    {
        return $this->inherited;
    }

    public function hasInherited(string $key): bool
    {
        return isset($this->inherited[$key]);
    }

    /** Las horas dualizadas que recibió por esa clave. */
    public function getReceivedHours(string $key): int
    {
        return $this->inherited[$key]['received'] ?? 0;
    }

    /** @param array{own?: int, received?: int} $hours */
    public function setInherited(string $key, array $hours = []): static
    {
        $this->inherited[$key] = $hours;

        return $this;
    }

    public function forgetInherited(string $key): static
    {
        unset($this->inherited[$key]);

        return $this;
    }
}
