<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\Company;
use App\Entity\Group;
use App\Entity\ProfessionalFamily;
use App\Entity\ProgrammeYear;
use App\Entity\Stay;
use App\Entity\StayTeacherHours;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Entity\TrainingPosition;
use App\Repository\CompanyRepository;
use App\Repository\GroupRepository;
use App\Repository\ProfessionalFamilyRepository;
use App\Repository\ProgrammeYearRepository;
use App\Repository\StayTeacherHoursRepository;
use App\Repository\TeacherRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Repository\TrainingPositionRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Cuando un docente sustituye a otro recibe lo que este tenía en el curso, de dos maneras:
 *
 * - Lo que admite a varias personas se **copia** y el sustituido lo conserva: docencia y tutoría de grupos, coordinación
 *   de niveles y enlace con empresas.
 * - Lo que es de una sola persona se **traspasa**: jefatura de familia, puestos que tutoriza y horas dualizadas. De los
 *   puestos y las horas, solo los de estancias sin terminar: las terminadas conservan a quien las siguió.
 *
 * La administración del centro y la global son de la persona y no se heredan. Lo recibido queda anotado en
 * {@see TeacherSubstitution}, y al terminar se devuelve eso y solo eso.
 *
 * No hay cadenas (a quien sustituye no se le puede sustituir) y una sustitución es de un solo curso: termina al activar otro.
 *
 * Los métodos que cambian algo guardan los cambios y avisan a quien tenga abiertas las estancias afectadas.
 */
final class TeacherReplacement
{
    private const string TEACHER     = 'teacher';
    private const string TUTOR       = 'tutor';
    private const string COORDINATOR = 'coordinator';
    private const string LIAISON     = 'liaison';
    private const string HEAD        = 'head';
    private const string POSITION    = 'position';
    private const string HOURS       = 'hours';

    public function __construct(
        private readonly TeacherSubstitutionRepository $substitutions,
        private readonly TeacherRepository $teachers,
        private readonly GroupRepository $groups,
        private readonly ProgrammeYearRepository $levels,
        private readonly CompanyRepository $companies,
        private readonly ProfessionalFamilyRepository $families,
        private readonly TrainingPositionRepository $positions,
        private readonly StayTeacherHoursRepository $hours,
        private readonly StayRealtimeNotifier $realtime,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * Empieza la sustitución de $replaced por $substitute, los dos del curso activo de su centro.
     *
     * @throws TeacherReplacementException
     */
    public function start(Teacher $replaced, Teacher $substitute, AcademicYear $year): TeacherSubstitution
    {
        // El error no sale de la transacción como excepción: cerraría el EntityManager.
        $result = $this->em->wrapInTransaction(function () use ($replaced, $substitute, $year): TeacherSubstitution|TeacherReplacementException {
            // Con el curso bloqueado, dos personas a la vez no pueden dejar dos sustitutos para el mismo docente.
            $this->em->lock($year, LockMode::PESSIMISTIC_WRITE);
            $error = $this->problem($replaced, $substitute, $year);
            if ($error !== null) {
                return $error;
            }

            $inherited = [];
            foreach ($this->assignmentsOf($replaced, $year) as $key => $item) {
                $own = $this->give($key, $item, $replaced, $substitute);
                if ($own !== null) {
                    $inherited[$key] = $own;
                }
            }

            $substitution = new TeacherSubstitution($year, $replaced, $substitute, $this->clock->now(), $inherited);
            $this->em->persist($substitution);

            return $substitution;
        });

        if ($result instanceof TeacherReplacementException) {
            throw $result;
        }
        $this->announce(array_keys($result->getInherited()));

        return $result;
    }

    /** Termina una sustitución y devuelve al sustituido lo que le siga correspondiendo. */
    public function end(TeacherSubstitution $substitution): void
    {
        $this->em->wrapInTransaction(function () use ($substitution): void {
            $this->em->lock($substitution->getAcademicYear(), LockMode::PESSIMISTIC_WRITE);
            $this->finish($substitution);
        });
        $this->announce(array_keys($substitution->getInherited()));
    }

    /**
     * Termina todas las sustituciones en curso de un curso académico (porque se activa otro).
     *
     * @return int cuántas eran
     */
    public function endAll(AcademicYear $year): int
    {
        $open = $this->substitutions->findOpenByAcademicYear($year);
        foreach ($open as $substitution) {
            $this->end($substitution);
        }

        return \count($open);
    }

    /**
     * Termina las sustituciones de un docente que se va (del curso, o de la plataforma si no se indica ninguno). Si era el
     * sustituto/a, lo recibido vuelve; si era el sustituido, quien le sustituye se queda con todo.
     *
     * @return list<TeacherSubstitution>
     */
    public function endForLeaver(Teacher $leaver, ?AcademicYear $year = null): array
    {
        $ended = $this->substitutions->findOpenInvolving($leaver, $year);
        foreach ($ended as $substitution) {
            if ($substitution->getSubstitute() === $leaver) {
                $this->end($substitution);
            } else {
                $substitution->end($this->clock->now());
                $this->em->flush();
            }
        }

        return $ended;
    }

    /**
     * Docentes activos del curso que pueden sustituir a otro: todos menos él y aquellos a quienes ya sustituyen.
     *
     * @return list<Teacher>
     */
    public function candidatesFor(Teacher $replaced, AcademicYear $year): array
    {
        $excluded = [$replaced];
        foreach ($this->substitutions->findOpenByAcademicYear($year) as $open) {
            $excluded[] = $open->getReplaced();
        }

        /** @var list<Teacher> $teachers */
        $teachers = $this->teachers->createByAcademicYearFilteredQuery($year)->getResult();

        return array_values(array_filter(
            $teachers,
            static fn (Teacher $t): bool => $t->isActive() && !\in_array($t, $excluded, true),
        ));
    }

    /**
     * Lo que recibiría quien sustituya a un docente.
     *
     * @return list<SubstitutionItem>
     */
    public function preview(Teacher $replaced, AcademicYear $year): array
    {
        $items = $this->assignmentsOf($replaced, $year);

        return array_map(self::describe(...), array_keys($items), array_values($items));
    }

    /**
     * Qué pasará al terminar una sustitución con lo que tiene ahora el sustituto/a.
     *
     * @return array{returned: list<SubstitutionItem>, kept: list<SubstitutionItem>}
     */
    public function breakdown(TeacherSubstitution $substitution): array
    {
        $substitute = $substitution->getSubstitute();
        $inherited  = $substitution->getInherited();
        $result     = ['returned' => [], 'kept' => []];

        foreach ($this->assignmentsOf($substitute, $substitution->getAcademicYear()) as $key => $item) {
            $result[isset($inherited[$key]) ? 'returned' : 'kept'][] = self::describe($key, $item);
        }
        foreach ($this->positionsIn(array_keys($inherited)) as $position) {
            if ($position->getAcademicTutor() === $substitute && !$this->isUnfinished($position->getStay())) {
                $result['kept'][] = self::describe(self::key(self::POSITION, $position->getId()->toRfc4122()), $position);
            }
        }

        return $result;
    }

    private function problem(Teacher $replaced, Teacher $substitute, AcademicYear $year): ?TeacherReplacementException
    {
        if ($replaced === $substitute || !$year->getTeachers()->contains($replaced) || !$year->getTeachers()->contains($substitute)) {
            return new TeacherReplacementException(TeacherReplacementException::INVALID_SUBSTITUTE);
        }

        // Al activar otro curso terminan las sustituciones: una que se registrara después no se podría terminar.
        $centre = $year->getEducationalCentre();
        $this->em->refresh($centre);
        if ($centre->getActiveAcademicYear() !== $year) {
            return new TeacherReplacementException(TeacherReplacementException::YEAR_CHANGED);
        }

        foreach ($this->substitutions->findOpenByAcademicYear($year) as $open) {
            if ($open->getReplaced() === $replaced) {
                return new TeacherReplacementException(TeacherReplacementException::ALREADY_REPLACED, $replaced, $open->getSubstitute());
            }
            if ($open->getSubstitute() === $replaced) {
                return new TeacherReplacementException(TeacherReplacementException::REPLACED_IS_SUBSTITUTE, $replaced, $open->getReplaced());
            }
            if ($open->getReplaced() === $substitute) {
                return new TeacherReplacementException(TeacherReplacementException::SUBSTITUTE_IS_REPLACED, $substitute, $open->getSubstitute());
            }
        }

        return null;
    }

    private function finish(TeacherSubstitution $substitution): void
    {
        $year       = $substitution->getAcademicYear();
        $replaced   = $substitution->getReplaced();
        $substitute = $substitution->getSubstitute();
        $inherited  = $substitution->getInherited();
        $substitution->end($this->clock->now());

        $others = array_filter(
            $this->substitutions->findOpenByAcademicYear($year),
            static fn (TeacherSubstitution $s): bool => $s->getSubstitute() === $substitute,
        );

        foreach (array_intersect_key($this->assignmentsOf($substitute, $year), $inherited) as $key => $item) {
            if ($this->stillNeeded($key, $others, $year)) {
                continue;
            }
            match (self::kindOf($key)) {
                self::TEACHER     => $item instanceof Group ? $item->removeTeacher($substitute) : null,
                self::TUTOR       => $item instanceof Group ? $item->removeTutor($substitute) : null,
                self::COORDINATOR => $item instanceof ProgrammeYear ? $item->removeCoordinator($substitute) : null,
                self::LIAISON     => $item instanceof Company ? $item->removeLiaison($substitute) : null,
                self::HEAD        => $item instanceof ProfessionalFamily ? $item->setHead($replaced) : null,
                self::POSITION    => $item instanceof TrainingPosition ? $item->setAcademicTutor($replaced) : null,
                default           => $item instanceof StayTeacherHours
                    ? $this->moveHours($item, $replaced, max(0, $item->getHours() - $inherited[$key]))
                    : null,
            };
        }
    }

    /**
     * Si lo copiado le sigue haciendo falta al sustituto/a por otro docente al que también sustituye. Se anota en esa otra
     * sustitución, para que se le quite cuando termine ella.
     *
     * @param array<TeacherSubstitution> $others
     */
    private function stillNeeded(string $key, array $others, AcademicYear $year): bool
    {
        if (\in_array(self::kindOf($key), [self::HEAD, self::POSITION, self::HOURS], true)) {
            return false;
        }
        foreach ($others as $other) {
            if (isset($this->assignmentsOf($other->getReplaced(), $year)[$key])) {
                $other->addInherited($key);

                return true;
            }
        }

        return false;
    }

    /**
     * Le da al sustituto/a algo del sustituido.
     *
     * @return int|null las horas que ya tenía por su cuenta (0 si no son horas), o null si no ha recibido nada porque ya lo tenía
     */
    private function give(
        string $key,
        Group|ProgrammeYear|Company|ProfessionalFamily|TrainingPosition|StayTeacherHours $item,
        Teacher $replaced,
        Teacher $substitute,
    ): ?int {
        if ($item instanceof StayTeacherHours) {
            $own = $this->hours->findOne($item->getStay(), $item->getGroup(), $substitute)?->getHours() ?? 0;
            $this->moveHours($item, $substitute, $item->getHours());

            return $own;
        }
        if ($item instanceof TrainingPosition) {
            $item->setAcademicTutor($substitute);

            return 0;
        }
        if ($item instanceof ProfessionalFamily) {
            $item->setHead($substitute);

            return 0;
        }

        $current = match (true) {
            $item instanceof ProgrammeYear       => $item->getCoordinators(),
            $item instanceof Company             => $item->getLiaisons(),
            self::kindOf($key) === self::TUTOR   => $item->getTutors(),
            default                              => $item->getTeachers(),
        };
        if ($current->contains($substitute)) {
            return null;
        }
        $current->add($substitute);

        return 0;
    }

    /** Pasa a otro docente parte de las horas dualizadas (o todas) de una fila, sumándolas a las que ya tuviera. */
    private function moveHours(StayTeacherHours $from, Teacher $to, int $amount): void
    {
        $target = $this->hours->findOne($from->getStay(), $from->getGroup(), $to);
        if ($target !== null) {
            $target->setHours($target->getHours() + $amount);
        } elseif ($amount > 0) {
            $this->em->persist(new StayTeacherHours($from->getStay(), $from->getGroup(), $to, $amount));
        }

        $from->setHours($from->getHours() - $amount);
        if ($from->getHours() === 0) {
            $this->em->remove($from);
        }
    }

    /**
     * Lo que tiene un docente en el curso y se hereda al sustituirle, por clave.
     *
     * @return array<string, Group|ProgrammeYear|Company|ProfessionalFamily|TrainingPosition|StayTeacherHours>
     */
    private function assignmentsOf(Teacher $teacher, AcademicYear $year): array
    {
        $today  = $this->clock->now()->setTime(0, 0);
        $result = [];
        foreach ($this->families->findByYearAndHead($year, $teacher) as $family) {
            $result[self::key(self::HEAD, $family->getId()->toRfc4122())] = $family;
        }
        foreach ($this->levels->findCoordinatedByTeacherInYear($year, $teacher) as $level) {
            $result[self::key(self::COORDINATOR, $level->getId()->toRfc4122())] = $level;
        }
        foreach ($this->groups->findTutoredByTeacherInYear($year, $teacher) as $group) {
            $result[self::key(self::TUTOR, $group->getId()->toRfc4122())] = $group;
        }
        foreach ($this->groups->findWithTeacherInYear($year, $teacher) as $group) {
            $result[self::key(self::TEACHER, $group->getId()->toRfc4122())] = $group;
        }
        foreach ($this->companies->findByCentreAndLiaison($year->getEducationalCentre(), $teacher) as $company) {
            $result[self::key(self::LIAISON, $company->getId()->toRfc4122())] = $company;
        }
        foreach ($this->positions->findByTutorInStaysEndingFrom($teacher, $year, $today) as $position) {
            $result[self::key(self::POSITION, $position->getId()->toRfc4122())] = $position;
        }
        foreach ($this->hours->findByTeacherInStaysEndingFrom($teacher, $year, $today) as $row) {
            $result[self::key(self::HOURS, $row->getStay()->getId()->toRfc4122(), $row->getGroup()->getId()->toRfc4122())] = $row;
        }

        return $result;
    }

    private function isUnfinished(Stay $stay): bool
    {
        return $stay->getEndDate()->format('Y-m-d') >= $this->clock->now()->format('Y-m-d');
    }

    /**
     * Avisa a quien tenga abiertas las estancias con puestos traspasados o devueltos.
     *
     * @param list<string> $keys
     */
    private function announce(array $keys): void
    {
        $stays = [];
        foreach ($this->positionsIn($keys) as $position) {
            $stays[$position->getStay()->getId()->toRfc4122()] = $position->getStay();
        }
        foreach ($stays as $stay) {
            $this->realtime->publishStayChanged($stay);
        }
    }

    /**
     * Los puestos que hay entre unas claves (los que se hayan borrado no salen).
     *
     * @param list<string> $keys
     *
     * @return list<TrainingPosition>
     */
    private function positionsIn(array $keys): array
    {
        $ids = [];
        foreach ($keys as $key) {
            if (self::kindOf($key) === self::POSITION) {
                $ids[] = substr($key, \strlen(self::POSITION) + 1);
            }
        }

        return $ids === [] ? [] : $this->positions->findByIds($ids);
    }

    private static function key(string ...$parts): string
    {
        return implode(':', $parts);
    }

    private static function kindOf(string $key): string
    {
        return explode(':', $key, 2)[0];
    }

    private static function describe(
        string $key,
        Group|ProgrammeYear|Company|ProfessionalFamily|TrainingPosition|StayTeacherHours $item,
    ): SubstitutionItem {
        $label = match (true) {
            $item instanceof Group            => $item->getProgrammeYear()->getLabel() . ' · ' . $item->getName(),
            $item instanceof ProgrammeYear    => $item->getLabel(),
            $item instanceof StayTeacherHours => $item->getStay()->getName() . ' · ' . $item->getGroup()->getName(),
            $item instanceof TrainingPosition => $item->getStay()->getName(),
            default                           => $item->getName(),
        };

        return new SubstitutionItem(
            self::kindOf($key),
            $label,
            position: $item instanceof TrainingPosition ? $item : null,
            hours: $item instanceof StayTeacherHours ? $item->getHours() : null,
        );
    }
}
