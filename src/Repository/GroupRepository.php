<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\Programme;
use App\Entity\ProgrammeYear;
use App\Entity\Teacher;
use App\Entity\Stay;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Group>
 */
class GroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Group::class);
    }

    /**
     * Grupos del curso en los que el docente es tutor/a o imparte clase (una consulta).
     *
     * @return list<array{id: mixed, name: string, programme: mixed}>
     */
    public function findTaughtByTeacherInYear(AcademicYear $year, Teacher $teacher): array
    {
        /** @var list<array{id: mixed, name: string, programme: mixed}> $rows */
        $rows = $this->createQueryBuilder('g')
            ->select('DISTINCT g.id AS id', 'g.name AS name', 'pr.id AS programme')
            ->join('g.programmeYear', 'py')
            ->join('py.programme', 'pr')
            ->where('pr.academicYear = :year')
            ->andWhere(':teacher MEMBER OF g.teachers OR :teacher MEMBER OF g.tutors')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->orderBy('g.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $rows;
    }

    /**
     * Grupos del curso en los que el docente imparte clase, con su nivel y su enseñanza.
     *
     * @return list<Group>
     */
    public function findWithTeacherInYear(AcademicYear $year, Teacher $teacher): array
    {
        return $this->findByMemberInYear('teachers', $year, $teacher);
    }

    /**
     * Grupos del curso que el docente tutoriza, con su nivel y su enseñanza.
     *
     * @return list<Group>
     */
    public function findTutoredByTeacherInYear(AcademicYear $year, Teacher $teacher): array
    {
        return $this->findByMemberInYear('tutors', $year, $teacher);
    }

    /**
     * @param 'teachers'|'tutors' $collection
     *
     * @return list<Group>
     */
    private function findByMemberInYear(string $collection, AcademicYear $year, Teacher $teacher): array
    {
        /** @var list<Group> $groups */
        $groups = $this->createQueryBuilder('g')
            ->addSelect('py', 'pr')
            ->join('g.programmeYear', 'py')
            ->join('py.programme', 'pr')
            ->where('pr.academicYear = :year')
            ->andWhere(':teacher MEMBER OF g.' . $collection)
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->orderBy('pr.name', 'ASC')
            ->addOrderBy('g.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $groups;
    }

    /**
     * Number of groups per level, keyed by level UUID (RFC4122). Single grouped query.
     *
     * @param  ProgrammeYear[] $levels
     * @return array<string, int>
     */
    public function countByLevel(array $levels): array
    {
        if ($levels === []) {
            return [];
        }

        // `IN (:lista)` con entidades convierte los ids a texto y no coincide con los ids binarios
        // (MySQL, o SQLite creado con migraciones): se compara uno a uno con tipo 'uuid' explícito.
        $qb = $this->createQueryBuilder('g')
            ->select('IDENTITY(g.programmeYear) AS lid', 'COUNT(g.id) AS cnt')
            ->groupBy('g.programmeYear');
        $conditions = [];
        foreach (array_values($levels) as $i => $item) {
            $conditions[] = 'g.programmeYear = :levels_' . $i;
            $qb->setParameter('levels_' . $i, $item->getId(), 'uuid');
        }
        $rows = $qb->where(implode(' OR ', $conditions))
            ->getQuery()
            ->getScalarResult();

        $uuidNorm = [];
        foreach ($levels as $level) {
            $rfc = $level->getId()->toRfc4122();
            $uuidNorm[$rfc]                      = $rfc;
            $uuidNorm[$level->getId()->toBinary()] = $rfc;
        }

        $map = [];
        foreach ($rows as $row) {
            $key = $uuidNorm[(string) $row['lid']] ?? (string) $row['lid'];
            $map[$key] = (int) $row['cnt'];
        }

        return $map;
    }

    /** @return Group[] */
    public function findByLevelOrderedByName(ProgrammeYear $level): array
    {
        return $this->createQueryBuilder('g')
            ->where('g.programmeYear = :level')
            ->setParameter('level', $level->getId(), 'uuid')
            ->orderBy('g.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByLevelAndId(ProgrammeYear $level, string $id): ?Group
    {
        return $this->createQueryBuilder('g')
            ->where('g.programmeYear = :level')
            ->andWhere('g.id = :id')
            ->setParameter('level', $level->getId(), 'uuid')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return Group[] */
    public function findByActiveYearOfCentreOrderedByName(EducationalCentre $centre, ?AcademicYear $year = null): array
    {
        $year ??= $centre->getActiveAcademicYear();
        if ($year === null) {
            return [];
        }

        return $this->createQueryBuilder('g')
            ->join('g.programmeYear', 'py')
            ->join('py.programme', 'prog')
            ->join('prog.professionalFamily', 'f')
            ->where('f.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('g.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns student and teacher counts for every group in the given academic year,
     * keyed by group UUID (RFC4122). Single query; avoids N+1 per group.
     *
     * @param  Group[] $groups  All groups in the year (used to normalise binary UUIDs from getScalarResult)
     * @return array<string, array{students: int, teachers: int}>
     */
    public function findCountsByAcademicYear(\App\Entity\AcademicYear $year, array $groups): array
    {
        if ($groups === []) {
            return [];
        }

        $rows = $this->getEntityManager()
            ->createQuery('
                SELECT g.id AS gid,
                       COUNT(DISTINCT s.id) AS students,
                       COUNT(DISTINCT t.id) AS teachers
                FROM App\Entity\Group g
                JOIN g.programmeYear py
                JOIN py.programme prog
                JOIN prog.professionalFamily f
                LEFT JOIN g.students s
                LEFT JOIN g.teachers t
                WHERE f.academicYear = :year
                GROUP BY g.id
            ')
            ->setParameter('year', $year->getId(), 'uuid')
            ->getScalarResult();

        // getScalarResult() returns UUIDs in binary form on MySQL.
        // Build a lookup map so either representation normalises to RFC4122.
        $uuidNorm = [];
        foreach ($groups as $group) {
            $rfc = $group->getId()->toRfc4122();
            $uuidNorm[$rfc]                        = $rfc;
            $uuidNorm[$group->getId()->toBinary()]  = $rfc;
        }
        $normalize = static fn (mixed $raw): string =>
            $uuidNorm[(string) $raw] ?? (string) $raw;

        $map = [];
        foreach ($rows as $row) {
            $map[$normalize($row['gid'])] = [
                'students' => (int) $row['students'],
                'teachers' => (int) $row['teachers'],
            ];
        }

        return $map;
    }

    /**
     * Returns groups for the centre's active year with programme and level data eagerly loaded,
     * sorted by programme family → programme → level → group name.
     *
     * @return Group[]
     */
    public function findByActiveYearOfCentreWithProgramme(EducationalCentre $centre, ?AcademicYear $year = null): array
    {
        $year ??= $centre->getActiveAcademicYear();
        if ($year === null) {
            return [];
        }

        return $this->createQueryBuilder('g')
            ->join('g.programmeYear', 'py')->addSelect('py')
            ->join('py.programme', 'prog')->addSelect('prog')
            ->join('prog.professionalFamily', 'f')
            ->where('f.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('prog.name', 'ASC')
            ->addOrderBy('py.name', 'ASC')
            ->addOrderBy('g.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Grupos (con su alumnado) de todas las enseñanzas de la estancia, ordenados por enseñanza,
     * nivel y grupo.
     *
     * @return list<Group>
     */
    public function findByStayWithStudents(Stay $stay): array
    {
        return $this->createQueryBuilder('g')
            ->leftJoin('g.students', 's')->addSelect('s')
            // Los grupos de cada alumno se cargan aquí para no lanzar una consulta por alumno al deducir sus enseñanzas.
            ->leftJoin('s.groups', 'sg')->addSelect('sg')
            ->leftJoin('sg.programmeYear', 'sgpy')->addSelect('sgpy')
            ->leftJoin('sgpy.programme', 'sgp')->addSelect('sgp')
            ->join('g.programmeYear', 'py')->addSelect('py')
            ->join('py.programme', 'p')->addSelect('p')
            ->where('EXISTS(SELECT 1 FROM ' . Stay::class . ' xs JOIN xs.programmeYears xy WHERE xs.id = :stay AND xy = py)')
            ->setParameter('stay', $stay->getId(), 'uuid')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('py.name', 'ASC')
            ->addOrderBy('g.name', 'ASC')
            ->addOrderBy('s.name.lastName', 'ASC')
            ->addOrderBy('s.name.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** ¿Imparte o tutoriza el docente algún grupo de algún nivel de la estancia? */
    public function isTeacherInStayProgrammes(Teacher $teacher, Stay $stay): bool
    {
        return $this->createQueryBuilder('g')
            ->select('1')
            ->join('g.programmeYear', 'py')
            ->leftJoin('g.teachers', 't')
            ->where('EXISTS(SELECT 1 FROM ' . Stay::class . ' xs JOIN xs.programmeYears xy WHERE xs.id = :stay AND xy = py)')
            ->andWhere(':teacher MEMBER OF g.tutors OR t.id = :teacher')
            ->setParameter('stay', $stay->getId(), 'uuid')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }
}
