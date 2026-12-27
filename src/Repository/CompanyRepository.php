<?php

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\Company;
use App\Entity\EducationalCentre;
use App\Entity\Stay;
use App\Entity\Teacher;
use App\Entity\TrainingPosition;
use App\Entity\Workcenter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Company>
 */
class CompanyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Company::class);
    }

    /**
     * Empresas del centro de las que el docente es enlace, con su número de trabajadores (una consulta).
     *
     * @return list<array{id: mixed, name: string, workers: int}>
     */
    public function findLiaisonSummaryForTeacher(EducationalCentre $centre, Teacher $teacher): array
    {
        /** @var list<array{id: mixed, name: string, workers: mixed}> $rows */
        $rows = $this->createQueryBuilder('c')
            ->select('c.id AS id', 'c.name AS name', 'COUNT(w.id) AS workers')
            ->join('c.liaisons', 'l')
            ->leftJoin('c.workers', 'w')
            ->where('c.educationalCentre = :centre')
            ->andWhere('l.id = :teacher')
            ->groupBy('c.id', 'c.name')
            ->orderBy('c.name', 'ASC')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'workers' => (int) $r['workers']], $rows);
    }

    /** Columnas ordenables: clave pública => campo DQL (allowlist contra inyección). */
    private const SORTABLE = [
        'name' => 'c.name',
        'city' => 'c.city',
        'vat_number' => 'c.vatNumber',
    ];

    /** @return Query<null, Company> */
    public function createByCentreFilteredQuery(EducationalCentre $centre, string $search = '', string $sort = '', string $sortDir = 'asc'): Query
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.educationalCentre = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid');

        $dir = strtolower($sortDir) === 'desc' ? 'DESC' : 'ASC';
        $qb->orderBy(self::SORTABLE[$sort] ?? 'c.name', isset(self::SORTABLE[$sort]) ? $dir : 'ASC');

        if ($search !== '') {
            $q = '%' . $search . '%';
            $qb->andWhere(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(c.name)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(c.vatNumber)) LIKE UNACCENT(LOWER(:q))',
                    'c.centreCode LIKE :q',
                    'UNACCENT(LOWER(c.city)) LIKE UNACCENT(LOWER(:q))',
                )
            )->setParameter('q', $q);
        }

        return $qb->getQuery();
    }

    /**
     * Companies of the centre with workers and liaisons fetch-joined and the
     * workcenter count resolved in the same query (Company has no inverse side).
     *
     * @return list<array{company: Company, workcenter_count: int}>
     */
    public function findByCentreFilteredForExport(EducationalCentre $centre, string $search = ''): array
    {
        $qb = $this->createQueryBuilder('c')
            ->select('c')
            ->addSelect('(SELECT COUNT(w.id) FROM ' . Workcenter::class . ' w WHERE w.company = c) AS workcenter_count')
            ->leftJoin('c.workers', 'wk')->addSelect('wk')
            ->leftJoin('c.liaisons', 'l')->addSelect('l')
            ->where('c.educationalCentre = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->orderBy('c.name', 'ASC');

        if ($search !== '') {
            $q = '%' . $search . '%';
            $qb->andWhere(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(c.name)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(c.vatNumber)) LIKE UNACCENT(LOWER(:q))',
                    'c.centreCode LIKE :q',
                    'UNACCENT(LOWER(c.city)) LIKE UNACCENT(LOWER(:q))',
                )
            )->setParameter('q', $q);
        }

        /** @var list<array{0: Company, workcenter_count: string|int}> $rows */
        $rows = $qb->getQuery()->getResult();

        return array_map(static fn (array $row): array => [
            'company'          => $row[0],
            'workcenter_count' => (int) $row['workcenter_count'],
        ], $rows);
    }

    /** @return list<Company> */
    public function findAllByCentre(EducationalCentre $centre): array
    {
        /** @var list<Company> $companies */
        $companies = $this->createQueryBuilder('c')
            ->where('c.educationalCentre = :centre')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $companies;
    }

    public function findByIdAndCentre(string $id, EducationalCentre $centre): ?Company
    {
        return $this->createQueryBuilder('c')
            ->where('c.id = :id')
            ->andWhere('c.educationalCentre = :centre')
            ->setParameter('id', $id, 'uuid')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** La empresa se identifica por CIF y código de centro (vacío si no tiene) dentro del centro educativo. */
    public function findByVatNumberAndCentre(string $vatNumber, EducationalCentre $centre, string $centreCode = ''): ?Company
    {
        return $this->createQueryBuilder('c')
            ->where('c.vatNumber = :vatNumber')
            ->andWhere('c.centreCode = :centreCode')
            ->andWhere('c.educationalCentre = :centre')
            ->setParameter('vatNumber', $vatNumber)
            ->setParameter('centreCode', $centreCode)
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Empresas del centro de las que el docente es enlace.
     *
     * @return list<Company>
     */
    public function findByCentreAndLiaison(EducationalCentre $centre, Teacher $teacher): array
    {
        /** @var list<Company> $companies */
        $companies = $this->createQueryBuilder('c')
            ->where('c.educationalCentre = :centre')
            ->andWhere(':teacher MEMBER OF c.liaisons')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $companies;
    }

    public function hasLiaisonInCentre(Teacher $teacher, EducationalCentre $centre): bool
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->join('c.liaisons', 'l')
            ->where('l.id = :teacher')
            ->andWhere('c.educationalCentre = :centre')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function hasLiaisonPositionInStay(Teacher $teacher, Stay $stay): bool
    {
        return (int) $this->getEntityManager()
            ->createQuery('
                SELECT COUNT(tp.id)
                FROM App\Entity\TrainingPosition tp
                JOIN tp.workcenter wc
                JOIN wc.company c
                JOIN c.liaisons l
                WHERE l.id = :teacherId AND tp.stay = :stay
            ')
            ->setParameter('teacherId', $teacher->getId(), 'uuid')
            ->setParameter('stay', $stay->getId(), 'uuid')
            ->getSingleScalarResult() > 0;
    }

    /**
     * Quick search by name / VAT / city for the global search palette.
     *
     * @return list<Company>
     */
    public function searchByCentre(EducationalCentre $centre, string $q, int $limit = 5): array
    {
        /** @var list<Company> $result */
        $result = $this->createByCentreFilteredQuery($centre, $q)
            ->setMaxResults($limit)
            ->getResult();

        return $result;
    }

    /**
     * Empresas del centro con algún puesto en el curso que no tienen ningún trabajador registrado,
     * de modo que no se les puede asignar tutor de empresa.
     *
     * @return list<Company>
     */
    public function findWithPositionsInYearWithoutWorkers(EducationalCentre $centre, AcademicYear $year): array
    {
        return $this->createQueryBuilder('c')
            ->distinct()
            ->join(Workcenter::class, 'w', 'WITH', 'w.company = c')
            ->join(TrainingPosition::class, 'tp', 'WITH', 'tp.workcenter = w')
            ->join('tp.stay', 's')
            ->where('c.educationalCentre = :centre')
            ->andWhere('s.academicYear = :year')
            ->andWhere('c.workers IS EMPTY')
            ->orderBy('c.name', 'ASC')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }
}
