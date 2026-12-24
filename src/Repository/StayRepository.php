<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\Stay;
use App\Entity\StudentYearProfile;
use App\Entity\Teacher;
use App\Entity\TrainingPositionState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Stay>
 */
class StayRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, Stay::class);
    }

    /**
     * @param list<'current'|'future'|'past'> $periods
     * @return Query<null, Stay>
     */
    public function createByCentreFilteredQuery(
        AcademicYear $year,
        string $search = '',
        string $familyId = '',
        string $programmeId = '',
        array $periods = ['current', 'future', 'past'],
        ?Teacher $viewer = null,
    ): Query {
        // Una estancia puede tener varias enseñanzas: se filtra con EXISTS (sin join) para
        // no duplicar filas ni romper la paginación.
        $qb = $this->createQueryBuilder('s')
            ->where('s.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('s.endDate', 'DESC')
            ->addOrderBy('s.startDate', 'DESC')
            ->addOrderBy('s.name', 'ASC');

        if ($search !== '') {
            $q = '%' . $search . '%';
            $qb->andWhere(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(s.name)) LIKE UNACCENT(LOWER(:q))',
                    $this->programmeExists('UNACCENT(LOWER({p}.name)) LIKE UNACCENT(LOWER(:q))'),
                )
            )->setParameter('q', $q);
        }

        if ($familyId !== '') {
            $qb->andWhere($this->programmeExists('{f}.id = :familyId'))
               ->setParameter('familyId', $familyId, 'uuid');
        }

        if ($programmeId !== '') {
            $qb->andWhere($this->programmeExists('{p}.id = :programmeId'))
               ->setParameter('programmeId', $programmeId, 'uuid');
        }

        $allPeriods = ['current', 'future', 'past'];
        $activePeriods = array_values(array_intersect($periods, $allPeriods));

        if ($activePeriods === []) {
            $qb->andWhere('1 = 0');
        } elseif (count($activePeriods) < 3) {
            $today = $this->clock->now()->setTime(0, 0, 0);
            $qb->setParameter('today', $today);

            $orConditions = $qb->expr()->orX();

            if (in_array('past', $activePeriods, true)) {
                $orConditions->add('s.endDate IS NOT NULL AND s.endDate < :today');
            }
            if (in_array('future', $activePeriods, true)) {
                $orConditions->add('s.startDate IS NOT NULL AND s.startDate > :today');
            }
            if (in_array('current', $activePeriods, true)) {
                $orConditions->add(
                    '(s.endDate IS NULL OR s.endDate >= :today) AND (s.startDate IS NULL OR s.startDate <= :today)'
                );
            }

            $qb->andWhere($orConditions);
        }

        $this->addViewerFilter($qb, $viewer);

        return $qb->getQuery();
    }

    /**
     * Carga de una vez los niveles (y sus enseñanzas) de las estancias dadas, para que mostrarlos en un listado
     * no lance una consulta por estancia. No devuelve nada: rellena las colecciones de las propias entidades.
     *
     * @param list<Stay> $stays
     */
    public function hydrateLevels(array $stays): void
    {
        if ($stays === []) {
            return;
        }

        $qb = $this->createQueryBuilder('s')
            ->select('s', 'sy', 'p')
            ->join('s.programmeYears', 'sy')
            ->join('sy.programme', 'p');
        UuidCondition::whereAnyOf($qb, 's.id', array_map(static fn (Stay $stay): Uuid => $stay->getId(), $stays));

        $qb->getQuery()->getResult();
    }

    /** @return Query<null, Stay> */
    public function findNoneQuery(): Query
    {
        return $this->createQueryBuilder('s')
            ->where('1 = 0')
            ->getQuery();
    }

    /** @return list<Stay> */
    public function findByYear(AcademicYear $year): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }

    /**
     * Otras estancias del mismo curso (origen posible para copiar puestos), más recientes primero.
     *
     * @return list<Stay>
     */
    public function findOthersByYear(AcademicYear $year, Stay $except): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.academicYear = :year')
            ->andWhere('s.id != :except')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('except', $except->getId(), 'uuid')
            ->orderBy('s.startDate', 'DESC')
            ->addOrderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function existsByNameAndYear(string $name, AcademicYear $year, ?Stay $exclude = null): bool
    {
        $qb = $this->createQueryBuilder('s')
            ->select('1')
            ->where('s.name = :name')
            ->andWhere('s.academicYear = :year')
            ->setParameter('name', $name)
            ->setParameter('year', $year->getId(), 'uuid')
            ->setMaxResults(1);

        if ($exclude !== null) {
            $qb->andWhere('s.id != :exclude')
               ->setParameter('exclude', $exclude->getId(), 'uuid');
        }

        return $qb->getQuery()->getOneOrNullResult() !== null;
    }

    public function findById(string $id): ?Stay
    {
        return $this->createQueryBuilder('s')
            ->where('s.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Stays not yet finished whose positions need attention, with per-stay counters.
     *
     * @return list<array{stay: Stay, free: int, missing_tutor: int, missing_mentor: int, done_unsigned: int}>
     */
    public function findPositionAlertsByStay(AcademicYear $year, ?Teacher $viewer = null): array
    {
        $today = $this->clock->now()->setTime(0, 0, 0);

        // tp.id IS NOT NULL guards against the LEFT JOIN row of stays with no positions
        $freeExpr          = 'SUM(CASE WHEN tp.id IS NOT NULL AND tp.student IS NULL THEN 1 ELSE 0 END)';
        $missingTutorExpr  = 'SUM(CASE WHEN tp.student IS NOT NULL AND tp.academicTutor IS NULL AND s.startDate <= :today THEN 1 ELSE 0 END)';
        $missingMentorExpr = 'SUM(CASE WHEN tp.student IS NOT NULL AND tp.workplaceMentor IS NULL AND s.startDate <= :today THEN 1 ELSE 0 END)';
        $doneUnsignedExpr  = 'SUM(CASE WHEN tp.state = :s_done AND tp.signed = :bfalse THEN 1 ELSE 0 END)';

        $qb = $this->createQueryBuilder('s')
            ->select('s')
            ->addSelect($freeExpr . ' AS free')
            ->addSelect($missingTutorExpr . ' AS missing_tutor')
            ->addSelect($missingMentorExpr . ' AS missing_mentor')
            ->addSelect($doneUnsignedExpr . ' AS done_unsigned')
            ->leftJoin('s.trainingPositions', 'tp')
            ->where('s.academicYear = :year')
            ->andWhere('s.endDate IS NULL OR s.endDate >= :today')
            ->groupBy('s.id')
            ->having("({$freeExpr} + {$missingTutorExpr} + {$missingMentorExpr} + {$doneUnsignedExpr}) > 0")
            ->orderBy('s.endDate', 'ASC')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('today', $today)
            ->setParameter('s_done', TrainingPositionState::DONE->value)
            ->setParameter('bfalse', false);

        $this->addViewerFilter($qb, $viewer);

        /** @var list<array{0: Stay, free: string|int, missing_tutor: string|int, missing_mentor: string|int, done_unsigned: string|int}> $rows */
        $rows = $qb->getQuery()->getResult();

        return array_map(static fn (array $row): array => [
            'stay'           => $row[0],
            'free'           => (int) $row['free'],
            'missing_tutor'  => (int) $row['missing_tutor'],
            'missing_mentor' => (int) $row['missing_mentor'],
            'done_unsigned'  => (int) $row['done_unsigned'],
        ], $rows);
    }

    /**
     * Enrolled students without an assigned position, per non-finished stay.
     *
     * @return list<array{stay: Stay, students_without_position: int}>
     */
    public function countStudentsWithoutPositionByStay(AcademicYear $year, ?Teacher $viewer = null): array
    {
        $today = $this->clock->now()->setTime(0, 0, 0);

        // COUNT(DISTINCT ...) on both sides neutralises the cartesian product of the two LEFT JOINs
        $expr = 'COUNT(DISTINCT st.id) - COUNT(DISTINCT IDENTITY(tp.student))';

        $qb = $this->createQueryBuilder('s')
            ->select('s')
            ->addSelect($expr . ' AS students_without_position')
            ->leftJoin('s.students', 'st', 'WITH', $this->takesFfeoe())
            ->leftJoin('s.trainingPositions', 'tp')
            ->where('s.academicYear = :year')
            ->andWhere('s.endDate IS NULL OR s.endDate >= :today')
            ->groupBy('s.id')
            ->having($expr . ' > 0')
            ->orderBy('s.endDate', 'ASC')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('today', $today);

        $this->addViewerFilter($qb, $viewer);

        /** @var list<array{0: Stay, students_without_position: string|int}> $rows */
        $rows = $qb->getQuery()->getResult();

        return array_map(static fn (array $row): array => [
            'stay'                      => $row[0],
            'students_without_position' => (int) $row['students_without_position'],
        ], $rows);
    }

    /**
     * Full-text search of stays by name or programme name, viewer-filtered.
     *
     * @return list<Stay>
     */
    public function searchByYearForViewer(AcademicYear $year, string $q, ?Teacher $viewer = null, int $limit = 5): array
    {
        $qb = $this->createQueryBuilder('s')
            ->where('s.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('q', '%' . $q . '%')
            ->orderBy('s.name', 'ASC')
            ->setMaxResults($limit);
        $qb->andWhere($qb->expr()->orX(
            'UNACCENT(LOWER(s.name)) LIKE UNACCENT(LOWER(:q))',
            $this->programmeExists('UNACCENT(LOWER({p}.name)) LIKE UNACCENT(LOWER(:q))'),
));
        $this->addViewerFilter($qb, $viewer);

        /** @var list<Stay> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    /**
     * Stays whose date range overlaps with [from, to] (NULL start/end = open-ended).
     * Eager-loads programme, family, and training positions for calendar rendering.
     *
     * @return list<Stay>
     */
    public function findOverlappingPeriod(
        AcademicYear $year,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
        ?Teacher $viewer = null,
    ): array {
        $qb = $this->createQueryBuilder('s')
            ->join('s.programmeYears', 'sy')->addSelect('sy')
            ->join('sy.programme', 'p')->addSelect('p')
            ->join('p.professionalFamily', 'f')->addSelect('f')
            ->leftJoin('s.trainingPositions', 'tp')->addSelect('tp')
            ->where('s.academicYear = :year')
            ->andWhere('(s.startDate IS NULL OR s.startDate <= :to)')
            ->andWhere('(s.endDate IS NULL OR s.endDate >= :from)')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->orderBy('s.startDate', 'ASC')
            ->addOrderBy('s.name', 'ASC');
        $this->addViewerFilter($qb, $viewer);

        /** @var list<Stay> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    /**
     * Returns aggregated stats for a list of stays using two queries
     * (one for training position stats, one for student counts) to avoid N+1.
     *
     * @param  Stay[] $stays
     * @return array<string, array{students: int, total_positions: int, occupied: int, free: int, signed: int, state_draft: int, state_pending: int, state_done: int}>
     */
    public function findStatsForStays(array $stays): array
    {
        if ($stays === []) {
            return [];
        }

        $em = $this->getEntityManager();

        // s IN (:array_of_entities) produces incorrect SQL for binary UUIDs on MySQL.
        // Use individual OR conditions with explicit 'uuid' type instead.
        $posQb = $em->createQueryBuilder()
            ->select(
                's.id AS stayId',
                'COUNT(tp.id) AS total',
                'COUNT(DISTINCT IDENTITY(tp.student)) AS students_with_position',
                'SUM(CASE WHEN tp.student IS NOT NULL THEN 1 ELSE 0 END) AS occupied',
                'SUM(CASE WHEN tp.signed = :btrue THEN 1 ELSE 0 END) AS signed_count',
                'SUM(CASE WHEN tp.state = :s_draft THEN 1 ELSE 0 END) AS state_draft',
                'SUM(CASE WHEN tp.state = :s_pending THEN 1 ELSE 0 END) AS state_pending',
                'SUM(CASE WHEN tp.state = :s_done THEN 1 ELSE 0 END) AS state_done',
                'COUNT(DISTINCT IDENTITY(wc.company)) AS companies',
            )
            ->from(Stay::class, 's')
            ->leftJoin('s.trainingPositions', 'tp')
            ->leftJoin('tp.workcenter', 'wc')
            ->groupBy('s.id')
            ->setParameter('btrue', true)
            ->setParameter('s_draft', TrainingPositionState::DRAFT->value)
            ->setParameter('s_pending', TrainingPositionState::PENDING->value)
            ->setParameter('s_done', TrainingPositionState::DONE->value);
        $posConds = [];
        foreach ($stays as $i => $stay) {
            $posConds[] = "s.id = :sid_{$i}";
            $posQb->setParameter("sid_{$i}", $stay->getId(), 'uuid');
        }
        $positionRows = $posQb->where(implode(' OR ', $posConds))->getQuery()->getScalarResult();

        $stQb = $em->createQueryBuilder()
            ->select('s.id AS stayId', 'COUNT(st.id) AS cnt')
            ->from(Stay::class, 's')
            ->leftJoin('s.students', 'st', 'WITH', $this->takesFfeoe())
            ->groupBy('s.id');
        $stConds = [];
        foreach ($stays as $i => $stay) {
            $stConds[] = "s.id = :sid_{$i}";
            $stQb->setParameter("sid_{$i}", $stay->getId(), 'uuid');
        }
        $studentRows = $stQb->where(implode(' OR ', $stConds))->getQuery()->getScalarResult();

        // getScalarResult() returns UUIDs in binary form on MySQL.
        // Build a lookup map so any representation normalises to RFC4122.
        $uuidNorm = [];
        foreach ($stays as $stay) {
            $rfc = $stay->getId()->toRfc4122();
            $uuidNorm[$rfc]                      = $rfc;
            $uuidNorm[$stay->getId()->toBinary()] = $rfc;
        }
        $normalize = static fn (mixed $raw): string =>
            $uuidNorm[(string) $raw] ?? (string) $raw;

        $studentMap = [];
        foreach ($studentRows as $row) {
            $studentMap[$normalize($row['stayId'])] = (int) $row['cnt'];
        }

        $stats = [];
        foreach ($positionRows as $row) {
            $id    = $normalize($row['stayId']);
            $total = (int) $row['total'];
            $occ   = (int) $row['occupied'];
            $stats[$id] = [
                'students'              => $studentMap[$id] ?? 0,
                'students_with_position'=> (int) $row['students_with_position'],
                'total_positions'       => $total,
                'occupied'              => $occ,
                'free'                  => $total - $occ,
                'companies'             => (int) $row['companies'],
                'signed'                => (int) $row['signed_count'],
                'state_draft'           => (int) $row['state_draft'],
                'state_pending'         => (int) $row['state_pending'],
                'state_done'            => (int) $row['state_done'],
            ];
        }

        // Fallback for stays with no positions or students (should not happen with LEFT JOIN, but defensive)
        foreach ($stays as $stay) {
            $id = $stay->getId()->toRfc4122();
            if (!isset($stats[$id])) {
                $stats[$id] = [
                    'students'               => $studentMap[$id] ?? 0,
                    'students_with_position' => 0,
                    'total_positions'        => 0,
                    'occupied'               => 0,
                    'free'                   => 0,
                    'companies'              => 0,
                    'signed'                 => 0,
                    'state_draft'            => 0,
                    'state_pending'          => 0,
                    'state_done'             => 0,
                ];
            }
        }

        return $stats;
    }

    /**
     * Condición EXISTS sobre las enseñanzas de la estancia `s`. Dentro de $condition están
     * disponibles los alias `xp` (enseñanza) y `xf` (su familia profesional).
     */
    /**
     * Condición DQL: el estudiante realiza la FFEOE de su curso, es decir, no consta en su ficha que no
     * la realice. Quien no la realiza no cuenta como alumnado de la estancia en los recuentos.
     */
    private function takesFfeoe(string $student = 'st', string $stay = 's'): string
    {
        $n = ++$this->existsCounter;

        return 'NOT EXISTS(SELECT 1 FROM ' . StudentYearProfile::class . ' nf' . $n
            . ' WHERE nf' . $n . '.student = ' . $student . ' AND nf' . $n . '.academicYear = ' . $stay . '.academicYear AND nf' . $n . '.takesFfeoe = false)';
    }

    private function programmeExists(string $condition): string
    {
        // Los alias de DQL son únicos en toda la consulta: cada subconsulta lleva los suyos, para poder
        // combinar búsqueda, familia y enseñanza. La condición se escribe con {p} (enseñanza) y {f} (familia).
        $n = ++$this->existsCounter;

        return 'EXISTS(SELECT 1 FROM ' . Stay::class . ' xs' . $n . ' JOIN xs' . $n . '.programmeYears xy' . $n . ' JOIN xy' . $n . '.programme xp' . $n
            . ' JOIN xp' . $n . '.professionalFamily xf' . $n
            . ' WHERE xs' . $n . ' = s AND (' . strtr($condition, ['{p}' => 'xp' . $n, '{f}' => 'xf' . $n]) . '))';
    }

    private int $existsCounter = 0;

    /**
     * @param bool $includeTutored también las estancias donde el docente es tutor/a dual docente de algún
     *                             puesto (el inicio las muestra aunque no gestione ni imparta en ellas)
     */
    private function addViewerFilter(QueryBuilder $qb, ?Teacher $viewer, bool $includeTutored = false): void
    {
        if ($viewer === null || $viewer->isAdmin()) {
            return;
        }

        $qb->join('s.academicYear', 'vvay')
           ->join('vvay.educationalCentre', 'vvc');

        // Cualquier nivel de la estancia que el docente coordine, o enseñanza suya cuya familia dirija o en la que imparta.
        $viaProgramme = 'EXISTS(SELECT 1 FROM ' . Stay::class . ' vs JOIN vs.programmeYears vvy JOIN vvy.programme vvp JOIN vvp.professionalFamily vvf WHERE vs = s AND ('
            . ':vViewer MEMBER OF vvy.coordinators'
            . ' OR vvf.head = :vViewer'
            . ' OR EXISTS(SELECT 1 FROM ' . Group::class . ' vg JOIN vg.programmeYear vgpy LEFT JOIN vg.teachers vgt WHERE vgpy = vvy AND (:vViewer MEMBER OF vg.tutors OR vgt.id = :vViewer))'
            . '))';

        $conditions = [
            'EXISTS(SELECT 1 FROM ' . EducationalCentre::class . ' vece JOIN vece.admins vcea WHERE vece = vvc AND vcea.id = :vViewer)',
            $viaProgramme,
            'EXISTS(SELECT 1 FROM App\Entity\TrainingPosition vtp JOIN vtp.workcenter vwc JOIN vwc.company vco JOIN vco.liaisons vli WHERE vtp.stay = s AND vli.id = :vViewer)',
        ];
        if ($includeTutored) {
            $conditions[] = 'EXISTS(SELECT 1 FROM App\Entity\TrainingPosition vtt WHERE vtt.stay = s AND vtt.academicTutor = :vViewer)';
        }

        $qb->andWhere($qb->expr()->orX(...$conditions))->setParameter('vViewer', $viewer->getId(), 'uuid');
    }

    // ── Inicio (consultas agregadas) ─────────────────────────────────────────
    //
    // El inicio se calcula en memoria sobre estas cuatro consultas, que no dependen del número de
    // estancias: una por estancias, otra por puestos, otra por estudiantes y otra por niveles de los
    // puestos libres. Todas parten de la estancia y aplican el mismo filtro de visibilidad.

    /**
     * Estancias del curso que la persona puede ver (más las que tutoriza), con enseñanzas y familias cargadas.
     *
     * @return list<Stay>
     */
    public function findForDashboard(AcademicYear $year, Teacher $viewer): array
    {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('sy', 'p', 'f')
            ->leftJoin('s.programmeYears', 'sy')
            ->leftJoin('sy.programme', 'p')
            ->leftJoin('p.professionalFamily', 'f')
            ->where('s.academicYear = :year')
            ->orderBy('s.startDate', 'ASC')
            ->addOrderBy('s.name', 'ASC')
            ->setParameter('year', $year->getId(), 'uuid');
        $this->addViewerFilter($qb, $viewer, true);

        /** @var list<Stay> $stays */
        $stays = $qb->getQuery()->getResult();

        return $stays;
    }

    /**
     * Un puesto por fila con sus datos escalares, sin entidades: estancia, estado, firma, estudiante, tutores,
     * empresa, fechas y preferencia.
     *
     * @return list<array{
     *     id: mixed, stay: mixed, state: mixed, signed: bool, student: mixed, tutor: mixed, mentor: mixed,
     *     workcenter: mixed, company: mixed, startDate: ?\DateTimeImmutable, endDate: ?\DateTimeImmutable,
     *     priorityUntil: ?\DateTimeImmutable, priorityLevel: mixed
     * }>
     */
    public function findDashboardPositionRows(AcademicYear $year, Teacher $viewer): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select(
                'tp.id AS id',
                's.id AS stay',
                'tp.state AS state',
                'tp.signed AS signed',
                'st.id AS student',
                'at.id AS tutor',
                'wm.id AS mentor',
                'wc.id AS workcenter',
                'co.id AS company',
                'tp.startDate AS startDate',
                'tp.endDate AS endDate',
                'tp.priorityUntil AS priorityUntil',
                'pl.id AS priorityLevel',
            )
            ->from(Stay::class, 's')
            ->join('s.trainingPositions', 'tp')
            ->leftJoin('tp.student', 'st')
            ->leftJoin('tp.academicTutor', 'at')
            ->leftJoin('tp.workplaceMentor', 'wm')
            ->leftJoin('tp.workcenter', 'wc')
            ->leftJoin('wc.company', 'co')
            ->leftJoin('tp.priorityProgrammeYear', 'pl')
            ->where('s.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid');
        $this->addViewerFilter($qb, $viewer, true);

        /** @var list<array{id: mixed, stay: mixed, state: mixed, signed: bool, student: mixed, tutor: mixed, mentor: mixed, workcenter: mixed, company: mixed, startDate: ?\DateTimeImmutable, endDate: ?\DateTimeImmutable, priorityUntil: ?\DateTimeImmutable, priorityLevel: mixed}> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    /**
     * Niveles a los que se ofertan los puestos libres (un par puesto-nivel por fila).
     *
     * @return list<array{positionId: mixed, level: mixed}>
     */
    public function findDashboardFreePositionLevelRows(AcademicYear $year, Teacher $viewer): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('tp.id AS positionId', 'py.id AS level')
            ->from(Stay::class, 's')
            ->join('s.trainingPositions', 'tp')
            ->join('tp.programmeYears', 'py')
            ->where('s.academicYear = :year')
            ->andWhere('tp.student IS NULL')
            ->setParameter('year', $year->getId(), 'uuid');
        $this->addViewerFilter($qb, $viewer, true);

        /** @var list<array{positionId: mixed, level: mixed}> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    /**
     * Estudiantes matriculados en cada estancia, con sus grupos (uno por fila; sin grupo, las columnas
     * del grupo van vacías). Los grupos de enseñanzas ajenas a la estancia los descarta quien lo llama.
     *
     * @return list<array{stay: mixed, student: mixed, level: mixed, programme: mixed, grp: mixed, groupName: ?string}>
     */
    public function findDashboardStudentRows(AcademicYear $year, Teacher $viewer): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('s.id AS stay', 'st.id AS student', 'py.id AS level', 'pr.id AS programme', 'g.id AS grp', 'g.name AS groupName')
            ->from(Stay::class, 's')
            ->join('s.students', 'st')
            ->leftJoin('st.groups', 'g')
            ->leftJoin('g.programmeYear', 'py')
            ->leftJoin('py.programme', 'pr')
            ->where('s.academicYear = :year')
            ->andWhere($this->takesFfeoe())
            ->setParameter('year', $year->getId(), 'uuid');
        $this->addViewerFilter($qb, $viewer, true);

        /** @var list<array{stay: mixed, student: mixed, level: mixed, programme: mixed, grp: mixed, groupName: ?string}> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    /**
     * Estancias del curso que ya han empezado (o empiezan en los próximos días) y todavía tienen
     * estudiantes con el puesto en borrador, con el número de puestos así.
     *
     * @return list<array{stay: Stay, drafts: int}>
     */
    public function findWithDraftPositionsStartingBefore(AcademicYear $year, \DateTimeImmutable $limit): array
    {
        $today = $this->clock->now()->setTime(0, 0, 0);

        /** @var list<array{0: Stay, drafts: string|int}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('s')
            ->addSelect('COUNT(tp.id) AS drafts')
            ->join('s.trainingPositions', 'tp')
            ->where('s.academicYear = :year')
            ->andWhere('s.startDate <= :limit')
            ->andWhere('s.endDate IS NULL OR s.endDate >= :today')
            ->andWhere('tp.state = :draft')
            ->andWhere('tp.student IS NOT NULL')
            ->groupBy('s.id')
            ->orderBy('s.startDate', 'ASC')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('limit', $limit)
            ->setParameter('today', $today)
            ->setParameter('draft', TrainingPositionState::DRAFT->value)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): array => ['stay' => $row[0], 'drafts' => (int) $row['drafts']], $rows);
    }
}
