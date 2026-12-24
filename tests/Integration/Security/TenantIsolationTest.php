<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\AcademicYear;
use App\Entity\Company;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\PersonName;
use App\Entity\ProfessionalFamily;
use App\Entity\Programme;
use App\Entity\ProgrammeYear;
use App\Entity\Stay;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Entity\TrainingPosition;
use App\Entity\Workcenter;
use App\Service\GroupAssignmentImporter;
use App\Service\GroupAssignmentRow;
use App\Tests\Integration\ControllerTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/** Los datos de un centro no se ven, no se tocan ni se enlazan desde otro centro. */
class TenantIsolationTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    private Teacher $directivo;
    private EducationalCentre $own;
    private EducationalCentre $other;
    private Group $ownGroup;
    private Group $otherGroup;
    private Teacher $foreigner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directivo = $this->teacher('directivo.1', 'Dirección', 'Propia');
        $this->foreigner = $this->teacher('ajeno.1', 'Marta', 'Pérez Gómez');
        $this->persist($this->directivo, $this->foreigner);

        [$this->own, $this->ownGroup]     = $this->centreWithGroup('41000001');
        [$this->other, $this->otherGroup] = $this->centreWithGroup('41000002');
        $this->own->addAdmin($this->directivo);
        $this->other->getActiveAcademicYear()?->addTeacher($this->foreigner);
        $this->otherGroup->addTeacher($this->foreigner);
        $this->flush();
    }

    // ── estudiantes ───────────────────────────────────────────────────────────

    public function testAStudentOfAnotherCentreCannotBeOpened(): void
    {
        $student = $this->student('1000001', $this->otherGroup);
        $this->loginAs($this->directivo, $this->own);

        $this->client->request('GET', $this->studentUrl($student, 'editar'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAStudentOfTheOwnCentreCanBeOpened(): void
    {
        $student = $this->student('1000001', $this->ownGroup);
        $this->loginAs($this->directivo, $this->own);

        $this->client->request('GET', $this->studentUrl($student, 'editar'));

        self::assertResponseIsSuccessful();
    }

    /** Quien ha pasado por dos centros no lo puede borrar uno de ellos: se llevaría los datos del otro. */
    public function testAStudentSharedWithAnotherCentreCannotBeDeleted(): void
    {
        $student = $this->student('1000001', $this->ownGroup, $this->otherGroup);
        $this->loginAs($this->directivo, $this->own);
        $token = $this->client->request('GET', $this->studentUrl($student, 'editar'))
            ->filter('form[action$="/eliminar"] [name="_token"]')->attr('value');

        $this->client->request('POST', $this->studentUrl($student, 'eliminar'), ['_token' => $token]);

        self::assertResponseRedirects();
        $this->em->clear();
        self::assertNotNull($this->em->find(Student::class, $student->getId()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'también está en otro centro');
    }

    /** Un estudiante con puesto no se puede borrar: se avisa en lugar de fallar con un error 500. */
    public function testAStudentWithPositionIsNotDeletedAndIsExplained(): void
    {
        $student  = $this->student('1000001', $this->ownGroup);
        $stay     = $this->stay($this->ownGroup);
        $stay->addStudent($student);
        $position = $this->position($stay, $this->company($this->own, 'B11111111'))->setStudent($student);
        $this->persist($position);
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->loginAs($this->directivo, $this->own);
        $token = $this->client->request('GET', $this->studentUrl($student, 'editar'))
            ->filter('form[action$="/eliminar"] [name="_token"]')->attr('value');

        $this->client->request('POST', $this->studentUrl($student, 'eliminar'), ['_token' => $token]);
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = OFF');

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'tiene estancias o puestos');
    }

    // ── docentes ──────────────────────────────────────────────────────────────

    public function testATeacherOfAnotherCentreCannotBeSetAsTutor(): void
    {
        $student  = $this->student('1000001', $this->ownGroup);
        $stay     = $this->stay($this->ownGroup);
        $stay->addStudent($student);
        $position = $this->position($stay, $this->company($this->own, 'B11111111'))->setStudent($student);
        $this->persist($position);
        $this->loginAs($this->directivo, $this->own);

        $live = $this->createLiveComponent('StayDetailComponent', ['stayId' => $stay->getId()->toRfc4122()], $this->client);
        $live->call('setAcademicTutor', [
            'positionId' => $position->getId()->toRfc4122(),
            'teacherId'  => $this->foreigner->getId()->toRfc4122(),
        ]);

        $this->em->clear();
        self::assertNull($this->em->find(TrainingPosition::class, $position->getId())?->getAcademicTutor());
    }

    /** Ser docente de enlace da acceso al centro: no se puede conceder a alguien ajeno a él. */
    public function testATeacherOfAnotherCentreCannotBeSetAsLiaison(): void
    {
        $company = $this->company($this->own, 'B11111111');
        $this->loginAs($this->directivo, $this->own);
        $url   = '/empresas/' . $company->getId()->toRfc4122();
        $token = $this->client->request('GET', $url)->filter('main form')->first()->filter('[name="_token"]')->attr('value');

        $this->client->request('POST', $url, [
            '_token'     => $token,
            'name'       => $company->getName(),
            'vat_number' => $company->getVatNumber(),
            'city'       => $company->getCity(),
            'liaisons'   => [$this->foreigner->getId()->toRfc4122()],
        ]);

        $this->em->clear();
        self::assertCount(0, $this->em->find(Company::class, $company->getId())?->getLiaisons() ?? []);
    }

    /** Un homónimo de otro centro no se asigna a un grupo de este: ganaría acceso a sus datos. */
    public function testAssignmentImportIgnoresNamesakesOfOtherCentres(): void
    {
        /** @var GroupAssignmentImporter $importer */
        $importer = self::getContainer()->get(GroupAssignmentImporter::class);

        $plan = $importer->plan($this->own, [[
            'group' => $this->ownGroup->getName(), 'teacher' => 'Pérez Gómez, Marta', 'firstName' => 'Marta', 'lastName' => 'Pérez Gómez',
        ]]);

        self::assertCount(1, $plan);
        self::assertSame(GroupAssignmentRow::UNKNOWN_TEACHER, $plan[0]->status);
    }

    // ── puestos ───────────────────────────────────────────────────────────────

    /** Un docente de enlace no puede pasar un puesto de su empresa a otra de la que no lo es. */
    public function testALiaisonCannotMoveAPositionToAnotherCompany(): void
    {
        $liaison   = $this->teacher('enlace.1', 'Luis', 'Enlace');
        $this->persist($liaison);
        $mine      = $this->company($this->own, 'B11111111')->addLiaison($liaison);
        $elsewhere = $this->company($this->own, 'B22222222');
        $stay      = $this->stay($this->ownGroup);
        $position  = $this->position($stay, $mine);
        $this->persist($position);
        $this->loginAs($liaison, $this->own);
        $url   = '/estancias/' . $stay->getId()->toRfc4122() . '/puesto/' . $position->getId()->toRfc4122() . '/editar';
        $token = $this->client->request('GET', $url)->filter('[name="_token"]')->last()->attr('value');

        $this->client->request('POST', $url, [
            '_token'             => $token,
            'workcenter_id'      => $this->workcenterOf($elsewhere)->getId()->toRfc4122(),
            'programme_year_ids' => [$this->ownGroup->getProgrammeYear()->getId()->toRfc4122()],
            'state'              => 'DRAFT',
        ]);

        $this->em->clear();
        $company = $this->em->find(TrainingPosition::class, $position->getId())?->getWorkcenter()?->getCompany();
        self::assertSame('B11111111', $company?->getVatNumber());
    }

    // ── ayudas ────────────────────────────────────────────────────────────────

    private function teacher(string $username, string $firstName, string $lastName): Teacher
    {
        return (new Teacher(new PersonName($firstName, $lastName)))->setUsername($username);
    }

    private function student(string $nie, Group ...$groups): Student
    {
        $student = (new Student(new PersonName('Ana', 'García')))->setStudentId($nie);
        foreach ($groups as $group) {
            $student->addGroup($group);
        }
        $this->persist($student);

        return $student;
    }

    private function studentUrl(Student $student, string $action): string
    {
        return '/admin/centros/' . $this->own->getId()->toRfc4122() . '/estudiantes/' . $student->getId()->toRfc4122() . '/' . $action;
    }

    /** @return array{EducationalCentre, Group} */
    private function centreWithGroup(string $code): array
    {
        $centre    = (new EducationalCentre())->setCode($code)->setName('IES ' . $code)->setCity('Sevilla');
        $year      = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $family    = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($year);
        $programme = (new Programme())->setName('DAW')->setProfessionalFamily($family)->setAcademicYear($year);
        $level     = (new ProgrammeYear())->setName('2.º')->setProgramme($programme);
        $group     = (new Group())->setName('2DAW')->setProgrammeYear($level);
        $this->persist($centre, $year, $family, $programme, $level, $group);
        $centre->setActiveAcademicYear($year);
        $this->flush();

        return [$centre, $group];
    }

    private function stay(Group $group): Stay
    {
        $level = $group->getProgrammeYear();
        $stay  = (new Stay())
            ->setName('Estancia')
            ->setAcademicYear($level->getProgramme()->getAcademicYear())
            ->addProgrammeYear($level)
            ->setStartDate(new \DateTimeImmutable('-1 day'))
            ->setEndDate(new \DateTimeImmutable('+30 days'));
        $this->persist($stay);

        return $stay;
    }

    private function company(EducationalCentre $centre, string $vat): Company
    {
        $company    = (new Company())->setName('Empresa ' . $vat)->setVatNumber($vat)->setCity('Sevilla')->setEducationalCentre($centre);
        $workcenter = (new Workcenter())->setName('Sede ' . $vat)->setCity('Sevilla')->setCompany($company);
        $this->persist($company, $workcenter);

        return $company;
    }

    private function workcenterOf(Company $company): Workcenter
    {
        return $this->em->getRepository(Workcenter::class)->findOneBy(['company' => $company])
            ?? throw new \LogicException('La empresa no tiene centro de trabajo.');
    }

    private function position(Stay $stay, Company $company): TrainingPosition
    {
        return (new TrainingPosition())
            ->setStay($stay)
            ->setWorkcenter($this->workcenterOf($company))
            ->addProgrammeYear($stay->getProgrammeYears()->first() ?: throw new \LogicException('Estancia sin niveles.'));
    }
}
