<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Company;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Worker;
use App\Repository\WorkerRepository;
use App\Tests\Integration\RepositoryTestCase;

class WorkerRepositoryTest extends RepositoryTestCase
{
    private WorkerRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var WorkerRepository $repo */
        $repo       = self::getContainer()->get(WorkerRepository::class);
        $this->repo = $repo;
    }

    /** Dos centros pueden trabajar con la misma persona: cada uno encuentra solo su registro. */
    public function testAWorkerIsFoundOnlyInItsOwnCentre(): void
    {
        $centreA = $this->makeCentre('23000001');
        $centreB = $this->makeCentre('23000002');
        $centreC = $this->makeCentre('23000003');
        $workerA = $this->makeWorker('12345678A', $centreA);
        $workerB = $this->makeWorker('12345678A', $centreB);
        $this->persist($centreA, $centreB, $centreC, $workerA, $workerB);

        self::assertSame($workerA, $this->repo->findByCentreAndNationalId($centreA, '12345678A'));
        self::assertSame($workerB, $this->repo->findByCentreAndNationalId($centreB, '12345678A'));
        self::assertNull($this->repo->findByCentreAndNationalId($centreC, '12345678A'));
        self::assertNull($this->repo->findByCentreAndNationalId($centreA, '99999999Z'));
    }

    public function testAWorkerCannotBeLinkedToACompanyOfAnotherCentre(): void
    {
        $worker  = $this->makeWorker('12345678A', $this->makeCentre('23000001'));
        $company = (new Company())->setName('Alfa')->setEducationalCentre($this->makeCentre('23000002'));

        $this->expectException(\LogicException::class);
        $company->addWorker($worker);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function makeCentre(string $code): EducationalCentre
    {
        return (new EducationalCentre())->setCode($code)->setName('IES ' . $code)->setCity('Linares');
    }

    private function makeWorker(string $nationalId, EducationalCentre $centre): Worker
    {
        return (new Worker(new PersonName('Ana', 'Garcia')))
            ->setNationalIdNumber($nationalId)
            ->setEducationalCentre($centre);
    }
}
