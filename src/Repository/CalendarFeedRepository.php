<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CalendarFeed;
use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CalendarFeed>
 */
class CalendarFeedRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CalendarFeed::class);
    }

    public function findFor(Teacher $teacher, EducationalCentre $centre): ?CalendarFeed
    {
        return $this->findOneBy(['teacher' => $teacher, 'educationalCentre' => $centre]);
    }

    public function findByToken(string $token): ?CalendarFeed
    {
        return $this->findOneBy(['tokenHash' => CalendarFeed::hash($token)]);
    }
}
