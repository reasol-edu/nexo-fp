<?php

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\ProfessionalFamily;
use App\Entity\ProgrammeYear;
use App\Entity\Teacher;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Teacher>
 */
class TeacherRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Teacher::class);
    }

    public function findById(string $id): ?Teacher
    {
        return $this->createQueryBuilder('t')
            ->where('t.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByAcademicYearAndId(AcademicYear $year, string $id): ?Teacher
    {
        return $this->createQueryBuilder('t')
            ->join('t.academicYears', 'ay')
            ->where('t.id = :id')
            ->andWhere('ay.id = :year')
            ->setParameter('id', $id, 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * El docente, solo si tiene alguna relación con el centro: figura en uno de sus cursos, lo administra, o
     * imparte, tutoriza, coordina o dirige algo en él. Con esto se resuelven los ids que llegan de los
     * formularios: enlazar a un docente ajeno le daría acceso a datos del centro.
     */
    public function findByCentreAndId(EducationalCentre $centre, string $id): ?Teacher
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->createQueryBuilder('t')
            ->where('t.id = :id')
            ->andWhere(
                'EXISTS(SELECT 1 FROM ' . AcademicYear::class . ' ay JOIN ay.teachers ayt WHERE ay.educationalCentre = :centre AND ayt = t)'
                . ' OR EXISTS(SELECT 1 FROM ' . EducationalCentre::class . ' ec JOIN ec.admins a WHERE ec.id = :centre AND a = t)'
                . ' OR EXISTS(SELECT 1 FROM ' . Group::class . ' g JOIN g.programmeYear gpy JOIN gpy.programme gp JOIN gp.academicYear gay'
                . ' WHERE gay.educationalCentre = :centre AND (t MEMBER OF g.teachers OR t MEMBER OF g.tutors))'
                . ' OR EXISTS(SELECT 1 FROM ' . ProgrammeYear::class . ' cpy JOIN cpy.programme cp JOIN cp.academicYear cay'
                . ' WHERE cay.educationalCentre = :centre AND t MEMBER OF cpy.coordinators)'
                . ' OR EXISTS(SELECT 1 FROM ' . ProfessionalFamily::class . ' f JOIN f.academicYear fay WHERE fay.educationalCentre = :centre AND f.head = t)'
            )
            ->setParameter('id', $id, 'uuid')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return Teacher[] */
    public function findAllOrderedByName(): array
    {
        return $this->createQueryBuilder('t')
            ->orderBy('t.name.lastName', 'ASC')
            ->addOrderBy('t.name.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return Query<null, Teacher> */
    public function createFilteredOrderedByNameQuery(string $search = ''): Query
    {
        $qb = $this->createQueryBuilder('t')
            ->orderBy('t.name.lastName', 'ASC')
            ->addOrderBy('t.name.firstName', 'ASC');

        if ($search !== '') {
            $q = '%' . $search . '%';
            $qb->where(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(t.name.firstName)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(t.name.lastName)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(t.username)) LIKE UNACCENT(LOWER(:q))',
                )
            )->setParameter('q', $q);
        }

        return $qb->getQuery();
    }

    /** @return Query<null, Teacher> */
    public function createByAcademicYearFilteredQuery(AcademicYear $year, string $search = ''): Query
    {
        $qb = $this->createQueryBuilder('t')
            ->join('t.academicYears', 'ay')
            ->where('ay.id = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('t.name.lastName', 'ASC')
            ->addOrderBy('t.name.firstName', 'ASC');

        if ($search !== '') {
            $q = '%' . $search . '%';
            $qb->andWhere(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(t.name.firstName)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(t.name.lastName)) LIKE UNACCENT(LOWER(:q))',
                    'UNACCENT(LOWER(t.username)) LIKE UNACCENT(LOWER(:q))',
                )
            )->setParameter('q', $q);
        }

        return $qb->getQuery();
    }

    /** @return Query<null, Teacher> */
    public function findNoneQuery(): Query
    {
        return $this->createQueryBuilder('t')
            ->where('1 = 0')
            ->getQuery();
    }

    public function findByUsername(string $username): ?Teacher
    {
        return $this->findOneBy(['username' => $username]);
    }

    public function findByEmailVerificationToken(string $token): ?Teacher
    {
        return $this->findOneBy(['emailVerificationToken' => Teacher::hashToken($token)]);
    }

    /**
     * ¿Está ya este correo asignado o pendiente de verificar por otro docente?
     * Coincidencia insensible a mayúsculas; se excluye al propio docente cuando
     * se pasa, para que el editor de perfil pueda «refrescar» su propio correo.
     */
    public function isEmailTakenByAnother(string $email, ?Teacher $exclude = null): bool
    {
        $qb = $this->createQueryBuilder('t')
            ->where('LOWER(t.email) = LOWER(:email) OR LOWER(t.pendingEmail) = LOWER(:email)')
            ->setParameter('email', $email)
            ->setMaxResults(1);

        if ($exclude !== null) {
            $qb->andWhere('t.id != :selfId')->setParameter('selfId', $exclude->getId(), 'uuid');
        }

        return $qb->getQuery()->getOneOrNullResult() !== null;
    }

    public function findByPasswordResetToken(string $token): ?Teacher
    {
        return $this->findOneBy(['passwordResetToken' => Teacher::hashToken($token)]);
    }

    /** Docente del curso con ese nombre y apellidos (sin distinguir mayúsculas); nunca un homónimo de otro centro. */
    public function findByAcademicYearAndFullName(AcademicYear $year, string $firstName, string $lastName): ?Teacher
    {
        return $this->createQueryBuilder('t')
            ->join('t.academicYears', 'ay')
            ->where('ay.id = :year')
            ->andWhere('LOWER(t.name.firstName) = LOWER(:firstName)')
            ->andWhere('LOWER(t.name.lastName) = LOWER(:lastName)')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('firstName', $firstName)
            ->setParameter('lastName', $lastName)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof Teacher) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /** @return Teacher[] */
    public function search(string $query, int $limit = 10): array
    {
        $q = '%' . $query . '%';

        return $this->createQueryBuilder('t')
            ->where('UNACCENT(LOWER(t.name.firstName)) LIKE UNACCENT(LOWER(:q))')
            ->orWhere('UNACCENT(LOWER(t.name.lastName)) LIKE UNACCENT(LOWER(:q))')
            ->orWhere('UNACCENT(LOWER(t.username)) LIKE UNACCENT(LOWER(:q))')
            ->setParameter('q', $q)
            ->orderBy('t.name.lastName', 'ASC')
            ->addOrderBy('t.name.firstName', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countActive(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.active = true')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countAdmins(): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.admin = true')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Quick search by name / username for the global search palette.
     *
     * @return list<Teacher>
     */
    public function searchByAcademicYear(AcademicYear $year, string $q, int $limit = 5): array
    {
        /** @var list<Teacher> $result */
        $result = $this->createByAcademicYearFilteredQuery($year, $q)
            ->setMaxResults($limit)
            ->getResult();

        return $result;
    }

    /**
     * Docentes activos del curso que tienen correo electrónico (destinatarios del resumen semanal).
     *
     * @return list<Teacher>
     */
    public function findWithEmailByAcademicYear(AcademicYear $year): array
    {
        return $this->getEntityManager()->createQuery('
            SELECT t
            FROM App\Entity\Teacher t
            JOIN t.academicYears ay
            WHERE ay.id = :year AND t.active = true AND t.email IS NOT NULL AND t.email <> \'\'
            ORDER BY t.name.lastName ASC, t.name.firstName ASC
        ')
        ->setParameter('year', $year->getId(), 'uuid')
        ->getResult();
    }

    /**
     * Docentes (profesorado y tutores de grupo) de todas las enseñanzas de la estancia.
     *
     * @return Teacher[]
     */
    public function findByStayProgrammesOrderedByName(\App\Entity\Stay $stay): array
    {
        return $this->getEntityManager()->createQuery('
            SELECT DISTINCT t
            FROM App\Entity\Teacher t, App\Entity\Group g
            JOIN g.programmeYear py
            WHERE EXISTS(SELECT 1 FROM App\Entity\Stay xs JOIN xs.programmeYears xy WHERE xs.id = :stay AND xy = py)
              AND (t MEMBER OF g.tutors OR t MEMBER OF g.teachers)
            ORDER BY t.name.lastName ASC, t.name.firstName ASC
        ')
        ->setParameter('stay', $stay->getId(), 'uuid')
        ->getResult();
    }

    /**
     * Docentes con alguna vinculación en el curso: imparten o tutorizan un grupo, coordinan una enseñanza,
     * dirigen una familia, administran el centro, son docentes de enlace de una empresa del centro o son
     * tutores duales docentes de un puesto de una estancia del curso.
     *
     * @return array<string, true> ids (RFC 4122) de los docentes vinculados
     */
    public function findConnectedIdsForYear(AcademicYear $year): array
    {
        $em     = $this->getEntityManager();
        $centre = $year->getEducationalCentre();

        $queries = [
            // Grupos del curso (profesorado y tutoría)
            ['SELECT DISTINCT t FROM App\Entity\Teacher t, App\Entity\Group g JOIN g.programmeYear py JOIN py.programme p
              WHERE p.academicYear = :year AND (t MEMBER OF g.tutors OR t MEMBER OF g.teachers)', 'year'],
            ['SELECT t FROM App\Entity\Teacher t WHERE EXISTS(SELECT 1 FROM App\Entity\ProgrammeYear cpy JOIN cpy.programme p JOIN cpy.coordinators c WHERE c = t AND p.academicYear = :year)', 'year'],
            ['SELECT t FROM App\Entity\Teacher t WHERE EXISTS(SELECT 1 FROM App\Entity\ProfessionalFamily f WHERE f.head = t AND f.academicYear = :year)', 'year'],
            ['SELECT t FROM App\Entity\Teacher t WHERE EXISTS(SELECT 1 FROM App\Entity\TrainingPosition tp JOIN tp.stay s WHERE tp.academicTutor = t AND s.academicYear = :year)', 'year'],
            ['SELECT t FROM App\Entity\Teacher t WHERE EXISTS(SELECT 1 FROM App\Entity\EducationalCentre c JOIN c.admins a WHERE a = t AND c = :centre)', 'centre'],
            ['SELECT t FROM App\Entity\Teacher t WHERE EXISTS(SELECT 1 FROM App\Entity\Company co JOIN co.liaisons l WHERE l = t AND co.educationalCentre = :centre)', 'centre'],
        ];

        $ids = [];
        foreach ($queries as [$dql, $param]) {
            $query = $em->createQuery($dql);
            $query->setParameter($param, $param === 'year' ? $year->getId() : $centre->getId(), 'uuid');
            foreach ($query->getResult() as $teacher) {
                $ids[$teacher->getId()->toRfc4122()] = true;
            }
        }

        return $ids;
    }

    /**
     * Docentes activos del curso sin correo electrónico: no reciben avisos ni el resumen semanal.
     *
     * @return list<Teacher>
     */
    public function findActiveWithoutEmailByAcademicYear(AcademicYear $year): array
    {
        return $this->getEntityManager()->createQuery('
            SELECT t
            FROM App\Entity\Teacher t
            JOIN t.academicYears ay
            WHERE ay.id = :year AND t.active = true AND (t.email IS NULL OR t.email = \'\')
            ORDER BY t.name.lastName ASC, t.name.firstName ASC
        ')
        ->setParameter('year', $year->getId(), 'uuid')
        ->getResult();
    }
}
