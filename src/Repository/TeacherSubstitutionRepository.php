<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<TeacherSubstitution>
 */
class TeacherSubstitutionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TeacherSubstitution::class);
    }

    /**
     * Las sustituciones en curso de un curso académico, con sus dos docentes.
     *
     * @return list<TeacherSubstitution>
     */
    public function findOpenByAcademicYear(AcademicYear $year): array
    {
        /** @var list<TeacherSubstitution> $result */
        $result = $this->createQueryBuilder('s')
            ->addSelect('r', 't')
            ->join('s.replaced', 'r')
            ->join('s.substitute', 't')
            ->where('s.academicYear = :year')
            ->andWhere('s.endedOn IS NULL')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('s.startedOn', 'ASC')
            ->getQuery()
            ->getResult();

        // La que se acaba de terminar sin guardar todavía consta como abierta en la base de datos.
        return array_values(array_filter($result, static fn (TeacherSubstitution $s): bool => $s->isOpen()));
    }

    public function findOpenByYearAndId(AcademicYear $year, string $id): ?TeacherSubstitution
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        /** @var TeacherSubstitution|null $result */
        $result = $this->createQueryBuilder('s')
            ->where('s.id = :id')
            ->andWhere('s.academicYear = :year')
            ->andWhere('s.endedOn IS NULL')
            ->setParameter('id', $id, 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result;
    }

    /**
     * Las sustituciones en curso en que participa un docente, de un lado o del otro. Sin curso, las de todos los centros.
     *
     * @return list<TeacherSubstitution>
     */
    public function findOpenInvolving(Teacher $teacher, ?AcademicYear $year = null): array
    {
        $qb = $this->createQueryBuilder('s')
            ->where('s.replaced = :teacher OR s.substitute = :teacher')
            ->andWhere('s.endedOn IS NULL')
            ->setParameter('teacher', $teacher->getId(), 'uuid');
        if ($year !== null) {
            $qb->andWhere('s.academicYear = :year')->setParameter('year', $year->getId(), 'uuid');
        }

        /** @var list<TeacherSubstitution> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }
}
