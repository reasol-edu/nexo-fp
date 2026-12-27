<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\ProfessionalFamily;
use App\Entity\Programme;
use App\Entity\Teacher;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProfessionalFamily>
 */
class ProfessionalFamilyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProfessionalFamily::class);
    }

    public function isFamilyHeadInCentre(Teacher $teacher, EducationalCentre $centre): bool
    {
        return (int) $this->createQueryBuilder('pf')
            ->select('COUNT(pf.id)')
            ->join('pf.academicYear', 'ay')
            ->where('pf.head = :teacher')
            ->andWhere('ay.educationalCentre = :centre')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /** @return Query<null, ProfessionalFamily> */
    public function createByAcademicYearFilteredQuery(AcademicYear $year, string $search = ''): Query
    {
        $qb = $this->createQueryBuilder('pf')
            ->where('pf.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('pf.name', 'ASC');

        if ($search !== '') {
            $qb->andWhere('UNACCENT(LOWER(pf.name)) LIKE UNACCENT(LOWER(:search))')
               ->setParameter('search', '%' . $search . '%');
        }

        return $qb->getQuery();
    }

    /**
     * Familias del curso que dirige el docente.
     *
     * @return list<ProfessionalFamily>
     */
    public function findByYearAndHead(AcademicYear $year, Teacher $head): array
    {
        /** @var list<ProfessionalFamily> $families */
        $families = $this->createQueryBuilder('pf')
            ->where('pf.academicYear = :year')
            ->andWhere('pf.head = :head')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('head', $head->getId(), 'uuid')
            ->orderBy('pf.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $families;
    }

    public function findByYearAndId(AcademicYear $year, string $id): ?ProfessionalFamily
    {
        return $this->createQueryBuilder('pf')
            ->where('pf.academicYear = :year')
            ->andWhere('pf.id = :id')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Families that have at least one programme visible to the teacher (head, group tutor or group teacher).
     *
     * @return ProfessionalFamily[]
     */
    public function findByAcademicYearVisibleToTeacher(AcademicYear $year, Teacher $teacher): array
    {
        return $this->createQueryBuilder('pf')
            ->where('pf.academicYear = :year')
            ->andWhere(
                'pf.head = :teacher
                OR EXISTS (
                    SELECT 1 FROM App\Entity\Programme p
                    WHERE p.professionalFamily = pf
                    AND (
                        EXISTS (
                            SELECT 1 FROM App\Entity\Group g
                            JOIN g.programmeYear py
                            WHERE py.programme = p AND :teacher MEMBER OF g.tutors
                        )
                        OR EXISTS (
                            SELECT 1 FROM App\Entity\Group g2
                            JOIN g2.programmeYear py2
                            WHERE py2.programme = p AND :teacher MEMBER OF g2.teachers
                        )
                    )
                )'
            )
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->orderBy('pf.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return ProfessionalFamily[] */
    public function findByAcademicYearFiltered(AcademicYear $year, string $search = ''): array
    {
        $qb = $this->createQueryBuilder('pf')
            ->where('pf.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('pf.name', 'ASC');

        if ($search !== '') {
            $qb->andWhere('UNACCENT(LOWER(pf.name)) LIKE UNACCENT(LOWER(:search))')
               ->setParameter('search', '%' . $search . '%');
        }

        return $qb->getQuery()->getResult();
    }

    /** @return Query<null, ProfessionalFamily> */
    public function findNoneQuery(): Query
    {
        return $this->createQueryBuilder('pf')->where('1 = 0')->getQuery();
    }
}
