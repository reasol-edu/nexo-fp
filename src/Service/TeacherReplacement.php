<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\Company;
use App\Entity\EducationalCentre;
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
 * Los métodos que cambian algo guardan los cambios y avisan a quien tenga abiertas las estancias afectadas. Para hacerlo
 * junto con otros cambios está {@see atomically()}. Cambiar puestos puede lanzar OptimisticLockException.
 */
final class TeacherReplacement
{
    /** Cuántas llamadas a atomically() hay en curso, una dentro de otra. */
    private int $depth = 0;

    /** @var array<string, true> claves cambiadas de las que falta avisar */
    private array $changed = [];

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
     * Ejecuta algo en una transacción y avisa de las estancias cambiadas cuando ya está todo guardado: antes, quien
     * recibiera el aviso volvería a leer los datos antiguos.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function atomically(\Closure $work): mixed
    {
        ++$this->depth;
        try {
            $result = $this->em->wrapInTransaction($work);
        } catch (\Throwable $e) {
            $this->changed = [];
            throw $e;
        } finally {
            --$this->depth;
        }

        if ($this->depth === 0) {
            $keys          = array_keys($this->changed);
            $this->changed = [];
            $this->announce($keys);
        }

        return $result;
    }

    /**
     * Activa otro curso del centro y termina las sustituciones del que deja de serlo.
     *
     * @return int cuántas eran
     */
    public function activateYear(EducationalCentre $centre, AcademicYear $year): int
    {
        return $this->atomically(function () use ($centre, $year): int {
            $ended = $this->leaveActiveYear($centre, $year);
            $centre->setActiveAcademicYear($year);

            return $ended;
        });
    }

    /**
     * Termina las sustituciones del curso activo de un centro, que va a dejar de serlo, y lo bloquea hasta el final de la
     * transacción para que no empiece otra mientras tanto. Hay que llamarlo dentro de {@see atomically()}.
     *
     * @return int cuántas eran
     */
    public function leaveActiveYear(EducationalCentre $centre, ?AcademicYear $next = null): int
    {
        $active = $centre->getActiveAcademicYear();
        if ($active === null || $active === $next) {
            return 0;
        }
        $this->em->lock($active, LockMode::PESSIMISTIC_WRITE);

        $open = $this->substitutions->findOpenByAcademicYear($active);
        foreach ($open as $substitution) {
            $this->end($substitution);
        }

        return \count($open);
    }

    /**
     * Empieza la sustitución de $replaced por $substitute, los dos del curso activo de su centro.
     *
     * @throws TeacherReplacementException
     */
    public function start(Teacher $replaced, Teacher $substitute, AcademicYear $year): TeacherSubstitution
    {
        // El error no sale de la transacción como excepción: cerraría el EntityManager.
        $result = $this->atomically(function () use ($replaced, $substitute, $year): TeacherSubstitution|TeacherReplacementException {
            // Con el curso bloqueado, dos personas a la vez no pueden dejar dos sustitutos para el mismo docente.
            $this->em->lock($year, LockMode::PESSIMISTIC_WRITE);
            $error = $this->problem($replaced, $substitute, $year);
            if ($error !== null) {
                return $error;
            }

            $others       = $this->openBy($substitute, $year);
            $substitution = new TeacherSubstitution($year, $replaced, $substitute, $this->clock->now());
            foreach ($this->assignmentsOf($replaced, $year) as $key => $item) {
                $received = $this->give($key, $item, $substitute, $others);
                if ($received === null) {
                    continue;
                }
                $substitution->setInherited($key, $received);
                // Lo que es de una sola persona se devuelve a la última de quien se recibió.
                if (\in_array(self::kindOf($key), [self::HEAD, self::POSITION], true)) {
                    foreach ($others as $other) {
                        $other->forgetInherited($key);
                    }
                }
            }
            $this->em->persist($substitution);
            $this->changed += array_fill_keys(array_keys($substitution->getInherited()), true);

            return $substitution;
        });

        if ($result instanceof TeacherReplacementException) {
            throw $result;
        }

        return $result;
    }

    /** Termina una sustitución y devuelve al sustituido lo que le siga correspondiendo. */
    public function end(TeacherSubstitution $substitution): void
    {
        $this->atomically(function () use ($substitution): void {
            $this->em->lock($substitution->getAcademicYear(), LockMode::PESSIMISTIC_WRITE);
            $this->finish($substitution);
            $this->changed += array_fill_keys(array_keys($substitution->getInherited()), true);
        });
    }

    /**
     * Termina las sustituciones de un docente que se va (del curso, o de la plataforma si no se indica ninguno). Si era el
     * sustituto/a, lo recibido vuelve; si era el sustituido, quien le sustituye se queda con todo.
     *
     * @return list<TeacherSubstitution>
     */
    public function endForLeaver(Teacher $leaver, ?AcademicYear $year = null): array
    {
        return $this->atomically(function () use ($leaver, $year): array {
            $ended = $this->substitutions->findOpenInvolving($leaver, $year);
            foreach ($ended as $substitution) {
                if ($substitution->getSubstitute() === $leaver) {
                    $this->end($substitution);
                } else {
                    $this->makePermanent($substitution);
                }
            }

            return $ended;
        });
    }

    /**
     * Un puesto eliminado que se vuelve a crear («Deshacer») tiene otro id: la sustitución por la que se tenía pasa a
     * referirse al nuevo. No guarda los cambios.
     */
    public function positionRestored(string $formerId, TrainingPosition $position): void
    {
        $former = self::key(self::POSITION, $formerId);
        foreach ($this->substitutions->findOpenByAcademicYear($position->getStay()->getAcademicYear()) as $substitution) {
            if ($substitution->hasInherited($former) && $substitution->getSubstitute() === $position->getAcademicTutor()) {
                $substitution->forgetInherited($former)
                    ->setInherited(self::key(self::POSITION, $position->getId()->toRfc4122()));
            }
        }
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

        return array_map(static fn (string $key): SubstitutionItem => self::describe($key, $items[$key]), array_keys($items));
    }

    /**
     * Qué pasará al terminar una sustitución con lo que tiene ahora el sustituto/a.
     *
     * @return array{returned: list<SubstitutionItem>, kept: list<SubstitutionItem>}
     */
    public function breakdown(TeacherSubstitution $substitution): array
    {
        $substitute = $substitution->getSubstitute();
        $year       = $substitution->getAcademicYear();
        $others     = array_filter($this->openBy($substitute, $year), static fn (TeacherSubstitution $s): bool => $s !== $substitution);
        $sharedWith = $this->sharedWith($others, $year);
        $result     = ['returned' => [], 'kept' => []];

        foreach ($this->assignmentsOf($substitute, $year) as $key => $item) {
            if (!$substitution->hasInherited($key) || isset($sharedWith[$key])) {
                $result['kept'][] = self::describe($key, $item);
            } elseif ($item instanceof StayTeacherHours) {
                $returned = $this->hoursToReturn($key, $item, $substitution, $others);
                foreach (['returned' => $returned, 'kept' => $item->getHours() - $returned] as $part => $hours) {
                    if ($hours > 0) {
                        $result[$part][] = self::describe($key, $item, $hours);
                    }
                }
            } else {
                $result['returned'][] = self::describe($key, $item);
            }
        }
        foreach ($this->positionsIn(array_keys($substitution->getInherited())) as $position) {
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
        $substitution->end($this->clock->now());
        $others     = $this->openBy($substitute, $year);
        $sharedWith = $this->sharedWith($others, $year);

        foreach (array_intersect_key($this->assignmentsOf($substitute, $year), $substitution->getInherited()) as $key => $item) {
            if (isset($sharedWith[$key])) {
                // Le sigue haciendo falta: se le quitará cuando termine esa otra.
                $sharedWith[$key]->setInherited($key);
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
                    ? $this->moveHours($item, $replaced, $this->hoursToReturn($key, $item, $substitution, $others))
                    : null,
            };
        }
    }

    /** El sustituido se va y quien le sustituye se queda con todo, como si siempre hubiera sido suyo. */
    private function makePermanent(TeacherSubstitution $substitution): void
    {
        $substitution->end($this->clock->now());
        foreach ($this->openBy($substitution->getSubstitute(), $substitution->getAcademicYear()) as $other) {
            foreach ($other->getInherited() as $key => $hours) {
                if (isset($hours['own'], $hours['received'])) {
                    $other->setInherited($key, ['own' => $hours['own'] + $substitution->getReceivedHours($key), 'received' => $hours['received']]);
                }
            }
        }
    }

    /**
     * Las sustituciones en curso que hace un docente.
     *
     * @return list<TeacherSubstitution>
     */
    private function openBy(Teacher $substitute, AcademicYear $year): array
    {
        return array_values(array_filter(
            $this->substitutions->findOpenByAcademicYear($year),
            static fn (TeacherSubstitution $s): bool => $s->getSubstitute() === $substitute,
        ));
    }

    /**
     * Lo que admite a varias personas y también tienen los sustituidos de esas sustituciones: por cada clave, una de ellas.
     *
     * @param array<TeacherSubstitution> $substitutions
     *
     * @return array<string, TeacherSubstitution>
     */
    private function sharedWith(array $substitutions, AcademicYear $year): array
    {
        $result = [];
        foreach ($substitutions as $substitution) {
            foreach (array_keys($this->assignmentsOf($substitution->getReplaced(), $year)) as $key) {
                if (!\in_array(self::kindOf($key), [self::HEAD, self::POSITION, self::HOURS], true)) {
                    $result[$key] = $substitution;
                }
            }
        }

        return $result;
    }

    /**
     * Cuántas horas de una fila del sustituto/a se devuelven: las que no eran suyas ni recibió de otros a quienes también
     * sustituye. Los cambios hechos a mano mientras tanto cuentan para el primero que vuelva.
     *
     * @param array<TeacherSubstitution> $others
     */
    private function hoursToReturn(string $key, StayTeacherHours $row, TeacherSubstitution $substitution, array $others): int
    {
        $notReturned = $substitution->getInherited()[$key]['own'] ?? 0;
        foreach ($others as $other) {
            $notReturned += $other->getReceivedHours($key);
        }

        return max(0, $row->getHours() - $notReturned);
    }

    /**
     * Le da al sustituto/a algo del sustituido.
     *
     * @param array<TeacherSubstitution> $others las demás sustituciones que hace
     *
     * @return array{own?: int, received?: int}|null lo que hay que anotar, o null si no ha recibido nada porque ya lo tenía
     */
    private function give(
        string $key,
        Group|ProgrammeYear|Company|ProfessionalFamily|TrainingPosition|StayTeacherHours $item,
        Teacher $substitute,
        array $others,
    ): ?array {
        if ($item instanceof StayTeacherHours) {
            $own = $this->hours->findOne($item->getStay(), $item->getGroup(), $substitute)?->getHours() ?? 0;
            foreach ($others as $other) {
                $own -= $other->getReceivedHours($key);
            }
            $received = $item->getHours();
            $this->moveHours($item, $substitute, $received);

            return ['own' => max(0, $own), 'received' => $received];
        }
        if ($item instanceof TrainingPosition) {
            $item->setAcademicTutor($substitute);

            return [];
        }
        if ($item instanceof ProfessionalFamily) {
            $item->setHead($substitute);

            return [];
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

        return [];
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
     * Avisa a quien tenga abiertas las estancias con puestos u horas traspasados o devueltos.
     *
     * @param list<string> $keys
     */
    private function announce(array $keys): void
    {
        $stays = [];
        foreach ($this->positionsIn($keys) as $position) {
            $stays[$position->getStay()->getId()->toRfc4122()] = true;
        }
        foreach ($keys as $key) {
            if (self::kindOf($key) === self::HOURS) {
                $stays[explode(':', $key)[1]] = true;
            }
        }
        foreach (array_keys($stays) as $stayId) {
            $this->realtime->publishStayChanged($stayId);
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
        ?int $hours = null,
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
            hours: $item instanceof StayTeacherHours ? $hours ?? $item->getHours() : null,
        );
    }
}
