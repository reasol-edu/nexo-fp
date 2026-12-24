<?php

namespace App\Repository;

use App\Entity\Company;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\ProfessionalFamily;
use App\Entity\ProgrammeYear;
use App\Entity\Teacher;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EducationalCentre>
 */
class EducationalCentreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EducationalCentre::class);
    }

    public function findByCode(string $code): ?EducationalCentre
    {
        return $this->findOneBy(['code' => $code]);
    }

    public function findById(string $id): ?EducationalCentre
    {
        return $this->createQueryBuilder('ec')
            ->where('ec.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByIdWithActiveYear(string $id): ?EducationalCentre
    {
        return $this->createQueryBuilder('ec')
            ->leftJoin('ec.activeAcademicYear', 'ay')
            ->addSelect('ay')
            ->where('ec.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** ¿Administra (equipo directivo) algún centro? */
    public function isAdminOfAny(Teacher $teacher): bool
    {
        return (int) $this->createQueryBuilder('ec')
            ->select('COUNT(ec.id)')
            ->join('ec.admins', 'a')
            ->where('a.id = :teacher')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('ec')
            ->select('COUNT(ec.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return EducationalCentre[] */
    public function findAllOrderedByName(): array
    {
        return $this->createQueryBuilder('ec')
            ->orderBy('ec.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return EducationalCentre[] */
    public function findAllWithActiveYear(): array
    {
        return $this->createQueryBuilder('ec')
            ->leftJoin('ec.activeAcademicYear', 'ay')
            ->addSelect('ay')
            ->orderBy('ec.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** Columnas ordenables: clave pública => campo DQL (allowlist contra inyección). */
    private const SORTABLE = [
        'code' => 'ec.code',
        'name' => 'ec.name',
        'city' => 'ec.city',
    ];

    /** @return Query<null, EducationalCentre> */
    public function createAllWithActiveYearFilteredQuery(string $search = '', string $sort = '', string $sortDir = 'asc'): Query
    {
        $qb = $this->createQueryBuilder('ec')
            ->leftJoin('ec.activeAcademicYear', 'ay')
            ->addSelect('ay');

        $dir = strtolower($sortDir) === 'desc' ? 'DESC' : 'ASC';
        $qb->orderBy(self::SORTABLE[$sort] ?? 'ec.name', isset(self::SORTABLE[$sort]) ? $dir : 'ASC');

        if ($search !== '') {
            $q = '%' . $search . '%';
            $qb->where(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(ec.name)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(ec.code)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(ec.city)) LIKE UNACCENT(LOWER(:q))',
                )
            )->setParameter('q', $q);
        }

        return $qb->getQuery();
    }

    /** Si $teacher puede trabajar en $centre: la misma regla que findAccessibleByTeacher(). */
    public function isAccessibleByTeacher(EducationalCentre $centre, Teacher $teacher): bool
    {
        if ($teacher->isAdmin()) {
            return true;
        }

        return $this->createAccessibleQueryBuilder($teacher)
            ->select('1')
            ->andWhere('ec.id = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /** @return EducationalCentre[] */
    public function findAccessibleByTeacher(Teacher $teacher): array
    {
        if ($teacher->isAdmin()) {
            return $this->findAllOrderedByName();
        }

        return $this->createAccessibleQueryBuilder($teacher)
            ->orderBy('ec.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Centros en los que el docente tiene alguna función: los administra, imparte o tutoriza un grupo, es enlace de
     * una empresa, dirige una familia o coordina un nivel. Es una sola consulta porque el acceso al centro activo
     * se comprueba en cada petición.
     */
    private function createAccessibleQueryBuilder(Teacher $teacher): QueryBuilder
    {
        return $this->createQueryBuilder('ec')
            ->where(
                'EXISTS(SELECT 1 FROM ' . EducationalCentre::class . ' aec JOIN aec.admins a WHERE aec = ec AND a.id = :teacher)'
                . ' OR EXISTS(SELECT 1 FROM ' . Group::class . ' g JOIN g.programmeYear gpy JOIN gpy.programme gp JOIN gp.academicYear gay'
                . ' WHERE gay.educationalCentre = ec AND (:teacher MEMBER OF g.teachers OR :teacher MEMBER OF g.tutors))'
                . ' OR EXISTS(SELECT 1 FROM ' . Company::class . ' co JOIN co.liaisons l WHERE co.educationalCentre = ec AND l.id = :teacher)'
                . ' OR EXISTS(SELECT 1 FROM ' . ProfessionalFamily::class . ' f JOIN f.academicYear fay WHERE fay.educationalCentre = ec AND f.head = :teacher)'
                . ' OR EXISTS(SELECT 1 FROM ' . ProgrammeYear::class . ' cpy JOIN cpy.programme cp JOIN cp.academicYear cay JOIN cpy.coordinators c'
                . ' WHERE cay.educationalCentre = ec AND c.id = :teacher)'
            )
            ->setParameter('teacher', $teacher->getId(), 'uuid');
    }
}
