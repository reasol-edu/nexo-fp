<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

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
use App\Entity\TrainingPositionState;
use App\Entity\Workcenter;
use App\Entity\Worker;
use App\Tests\Integration\ControllerTestCase;
use App\Tests\Mercure\CollectingHub;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;

class StayControllerTest extends ControllerTestCase
{
    use MailerAssertionsTrait;

    // ── index ─────────────────────────────────────────────────────────────────

    public function testIndexRedirectsWhenNoTenantSelected(): void
    {
        $admin = $this->makeAdmin('admin.1');
        $this->persist($admin);
        $this->loginAs($admin); // no centre → no tenant

        $this->client->request('GET', '/estancias');

        self::assertResponseRedirects();
        self::assertStringContainsString('/centro', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testIndexIsAccessibleWithTenant(): void
    {
        [$admin, $centre, $year] = $this->makeAdminCentreYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias');

        self::assertResponseIsSuccessful();
    }

    // ── new ───────────────────────────────────────────────────────────────────

    public function testNewRedirectsWhenNoActiveYear(): void
    {
        $admin  = $this->makeAdmin('admin.1');
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES Test')->setCity('Sevilla');
        $this->persist($admin, $centre); // no active year
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/nueva');

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testNewGetRendersForm(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $this->persist($admin, $centre, $year, $family, $programme);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/nueva');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main form');
    }

    public function testNewPostCreatesStayAndRedirectsToIndex(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $this->persist($admin, $centre, $year, $family, $programme);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/nueva', [
            '_token'       => $token,
            'name'          => 'Estancia DAW 2025',
            'programme_year_ids' => [$this->level($programme)->getId()->toRfc4122()],
            'start_date'   => '2025-03-01',
            'end_date'     => '2025-06-30',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testNewPostStoresTheCalculateByTeacherSetting(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $this->persist($admin, $centre, $year, $family, $programme);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');
        self::assertSelectorExists('input[type="checkbox"][name="calculate_by_teacher"]');
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/nueva', [
            '_token'               => $token,
            'name'                 => 'Estancia con reparto',
            'programme_year_ids'   => [$this->level($programme)->getId()->toRfc4122()],
            'start_date'           => '2025-03-01',
            'end_date'             => '2025-06-30',
            'calculate_by_teacher' => '1',
        ]);

        self::assertResponseRedirects();
        $this->em->clear();
        $created = $this->em->getRepository(Stay::class)->findOneBy(['name' => 'Estancia con reparto']);
        self::assertTrue($created->isCalculateByTeacher());
    }

    public function testEditPostTogglesTheCalculateByTeacherSetting(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);
        $stayId = $stay->getId()->toRfc4122();
        $fields = [
            'name'          => 'Estancia DAW 2025',
            'programme_year_ids' => [$this->level($programme)->getId()->toRfc4122()],
            'start_date'    => '2025-03-01',
            'end_date'      => '2025-06-30',
        ];

        $crawler = $this->client->request('GET', '/estancias/' . $stayId . '/editar');
        $this->client->request('POST', '/estancias/' . $stayId . '/editar', $fields + [
            '_token' => $crawler->filter('[name="_token"]')->first()->attr('value'),
            'calculate_by_teacher' => '1',
        ]);
        $this->em->clear();
        self::assertTrue($this->em->find(Stay::class, $stay->getId())->isCalculateByTeacher());

        // Con la casilla marcada, el formulario la muestra activada y al desmarcarla se desactiva.
        $crawler = $this->client->request('GET', '/estancias/' . $stayId . '/editar');
        self::assertSelectorExists('input[name="calculate_by_teacher"][checked]');
        $this->client->request('POST', '/estancias/' . $stayId . '/editar', $fields + [
            '_token' => $crawler->filter('[name="_token"]')->first()->attr('value'),
        ]);
        $this->em->clear();
        self::assertFalse($this->em->find(Stay::class, $stay->getId())->isCalculateByTeacher());
    }

    public function testNewPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $this->persist($admin, $centre, $year, $family, $programme);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('POST', '/estancias/nueva', [
            '_token'       => 'token-invalido',
            'name'          => 'Estancia DAW 2025',
            'programme_year_ids' => [$this->level($programme)->getId()->toRfc4122()],
            'start_date'   => '2025-03-01',
            'end_date'     => '2025-06-30',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testNewPostWithEmptyNameRendersFormAgain(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $this->persist($admin, $centre, $year, $family, $programme);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/nueva', [
            '_token'       => $token,
            'name'         => '',
            'programme_id' => $programme->getId()->toRfc4122(),
            'start_date'   => '2025-03-01',
            'end_date'     => '2025-06-30',
        ]);

        self::assertResponseIsSuccessful();
    }

    public function testNewPostWithDuplicateNameRendersFormAgain(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia Existente', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/nueva', [
            '_token'       => $token,
            'name'         => 'Estancia Existente',
            'programme_id' => $programme->getId()->toRfc4122(),
            'start_date'   => '2025-03-01',
            'end_date'     => '2025-06-30',
        ]);

        self::assertResponseIsSuccessful();
    }

    public function testNewPostWithEndDateBeforeStartRendersFormAgain(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $this->persist($admin, $centre, $year, $family, $programme);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/nueva', [
            '_token'       => $token,
            'name'          => 'Estancia DAW 2025',
            'programme_year_ids' => [$this->level($programme)->getId()->toRfc4122()],
            'start_date'   => '2025-06-30',
            'end_date'     => '2025-03-01', // antes del inicio
        ]);

        self::assertResponseIsSuccessful();
    }

    // ── show ──────────────────────────────────────────────────────────────────

    public function testShowRendersStayPage(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testShowRendersWithEnrolledStudentWithoutPosition(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $level, $group, $student);
        $stay->addStudent($student);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testShowDeniedToUnrelatedTeacher(): void
    {
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $teacher = $this->makeTeacher('unrelated.show');
        $this->persist($globalAdmin, $teacher, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
    }

    public function testShowGrantedToTeacherInGroup(): void
    {
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay         = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $teacher      = $this->makeTeacher('teacher.in.group');
        $programmeYear = $this->level($programme);
        $group        = (new Group())->setName('DAW1A')->setProgrammeYear($programmeYear);
        $this->persist($globalAdmin, $teacher, $centre, $year, $family, $programme, $stay, $programmeYear, $group);
        $group->addTeacher($teacher);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testShowReturns404ForStayFromDifferentYear(): void
    {
        $admin   = $this->makeAdmin('admin.1');
        $centre  = (new EducationalCentre())->setCode('41000001')->setName('IES Test')->setCity('Sevilla');
        $year    = (new AcademicYear())->setName('2024-2025')->setEducationalCentre($centre);
        $yearOld = (new AcademicYear())->setName('2023-2024')->setEducationalCentre($centre);
        $family  = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($year);
        $prog    = (new Programme())->setName('DAW')->setProfessionalFamily($family)->setAcademicYear($year);
        // Stay belongs to yearOld, but centre's active year is year
        $stay    = $this->makeStay('Estancia Antigua', $yearOld, $prog);
        $this->persist($admin, $centre, $year, $yearOld, $family, $prog, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    // ── edit ──────────────────────────────────────────────────────────────────

    public function testEditGetRendersForm(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main form');
    }

    public function testEditPostSavesChangesAndRedirectsToShow(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId  = $stay->getId()->toRfc4122();
        $crawler = $this->client->request('GET', '/estancias/' . $stayId . '/editar');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/editar', [
            '_token'        => $token,
            'name'          => 'Estancia DAW Modificada',
            'programme_year_ids' => [$this->level($programme)->getId()->toRfc4122()],
            'start_date'    => '2025-03-01',
            'end_date'      => '2025-06-30',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias/' . $stayId, (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        $updated = $this->em->find(Stay::class, $stay->getId());
        self::assertSame('Estancia DAW Modificada', $updated->getName());
    }

    public function testEditPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId = $stay->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/editar', [
            '_token'     => 'token-invalido',
            'name'       => 'Hack',
            'start_date' => '2025-03-01',
            'end_date'   => '2025-06-30',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditDeniesTeacherWithoutPermission(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $teacher = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $teacher);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/editar');

        self::assertResponseStatusCodeSame(403);
    }

    // ── delete ────────────────────────────────────────────────────────────────

    public function testDeleteStayDeletesEntityAndRedirectsToIndex(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia a Borrar', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId  = $stay->getId()->toRfc4122();
        $crawler = $this->client->request('GET', '/estancias/' . $stayId);
        $token   = $crawler->filter('form[action*="' . $stayId . '/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/eliminar', ['_token' => $token]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias', (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        self::assertNull($this->em->find(Stay::class, $stay->getId()));
    }

    public function testDeleteStayWithPositionsDeletesStayAndPositions(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia con puestos', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $position   = $this->makePosition($stay, $workcenter);
        $position->setStudent($student)->addProgrammeYear($level);
        $stay->addStudent($student);
        $this->persist($admin, $centre, $year, $family, $programme, $level, $group, $student, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->em->clear();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId();

        $crawler = $this->client->request('GET', '/estancias/' . $stayId);
        $token   = $crawler->filter('form[action*="' . $stayId . '/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/eliminar', ['_token' => $token]);

        self::assertResponseRedirects();

        $this->em->clear();
        self::assertNull($this->em->find(Stay::class, $stay->getId()));
        self::assertNull($this->em->find(TrainingPosition::class, $positionId));
    }

    public function testDeleteStayWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId = $stay->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/eliminar', ['_token' => 'token-invalido']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testDeleteDeniesTeacherWithoutPermission(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $teacher = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $teacher);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        // Even with a (hypothetical) valid CSRF token, access is denied before the CSRF check
        $stayId = $stay->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/eliminar', ['_token' => 'any']);

        self::assertResponseStatusCodeSame(403);
    }

    // ── new position ──────────────────────────────────────────────────────────

    public function testNewPositionGetRendersForm(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/nuevo-puesto');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main form');
    }

    public function testNewPositionPostCreatesPositionAndRedirectsToShow(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId  = $stay->getId()->toRfc4122();
        $crawler = $this->client->request('GET', '/estancias/' . $stayId . '/nuevo-puesto');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/nuevo-puesto', [
            '_token'       => $token,
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'count'        => '1',
            'details'      => '',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias/' . $stayId, (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testNewPositionPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId = $stay->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/nuevo-puesto', [
            '_token'        => 'token-invalido',
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'count'         => '1',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testNewPositionDeniesTeacherWithoutPermission(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $teacher = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $teacher);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/nuevo-puesto');

        self::assertResponseStatusCodeSame(403);
    }

    public function testNewPositionAccessibleToLiaison(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $liaison = $this->makeTeacher('liaison.newpos');
        $company = $this->makeCompany($centre);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $liaison, $company);
        $company->addLiaison($liaison);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($liaison, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/nuevo-puesto');

        self::assertResponseIsSuccessful();
    }

    public function testNewPositionForbiddenToNonLiaison(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $teacher = $this->makeTeacher('teacher.newpos.denied');
        $company = $this->makeCompany($centre);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $teacher, $company);
        // teacher is NOT added as liaison
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/nuevo-puesto');

        self::assertResponseStatusCodeSame(403);
    }

    // ── delete position ───────────────────────────────────────────────────────

    public function testDeletePositionDeletesEntityAndRedirectsToShow(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/estancias/' . $stayId);
        $token   = $crawler->filter('form[action*="/puesto/' . $positionId . '/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/eliminar', ['_token' => $token]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias/' . $stayId, (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        self::assertNull($this->em->find(TrainingPosition::class, $position->getId()));
    }

    public function testDeletedPositionCanBeRestoredWithItsWorkcenterAndLevels(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $stay->addStudent($student);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $position->addProgrammeYear($level)->setDetails('Horario de mañana');
        $this->persist($admin, $centre, $year, $family, $programme, $level, $group, $student, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/estancias/' . $stayId);
        self::assertSelectorNotExists('form[action$="/puesto/restaurar"]');
        $token = $crawler->filter('form[action*="/puesto/' . $positionId . '/eliminar"] [name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/eliminar', ['_token' => $token]);

        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('form[action$="/puesto/restaurar"]');
        $restoreToken = $crawler->filter('form[action$="/puesto/restaurar"] [name="_token"]')->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/restaurar', ['_token' => $restoreToken]);
        self::assertResponseRedirects('/estancias/' . $stayId);

        $this->em->clear();
        $positions = $this->em->getRepository(TrainingPosition::class)->findBy(['stay' => $stay->getId()]);
        self::assertCount(1, $positions);
        self::assertSame($workcenter->getId()->toRfc4122(), $positions[0]->getWorkcenter()?->getId()->toRfc4122());
        self::assertSame('Horario de mañana', $positions[0]->getDetails());
        self::assertCount(1, $positions[0]->getProgrammeYears());

        // Solo se puede deshacer una vez.
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/restaurar', ['_token' => $restoreToken]);
        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(TrainingPosition::class)->findBy(['stay' => $stay->getId()]));
    }

    public function testDeletePositionWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/eliminar', ['_token' => 'token-invalido']);

        self::assertResponseStatusCodeSame(403);
    }

    // ── duplicate position ────────────────────────────────────────────────────

    public function testDuplicatePositionCreatesACopyAndRedirectsToEditPage(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $level      = $this->level($programme);
        $position   = $this->makePosition($stay, $workcenter);
        $position->setDetails('Tareas de desarrollo web');
        $position->addProgrammeYear($level);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $level, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/estancias/' . $stayId);
        $token   = $crawler->filter('form[action*="/puesto/' . $positionId . '/duplicar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/duplicar', ['_token' => $token]);

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias/' . $stayId . '/puesto/', $location);
        self::assertStringContainsString('/editar', $location);

        // La copia tiene los mismos datos que el original
        $this->em->clear();
        preg_match('#/puesto/([^/]+)/editar#', $location, $m);
        $copy = $this->em->find(TrainingPosition::class, \Symfony\Component\Uid\Uuid::fromString($m[1]));
        self::assertNotNull($copy);
        self::assertSame($workcenter->getId()->toRfc4122(), $copy->getWorkcenter()->getId()->toRfc4122());
        self::assertSame('Tareas de desarrollo web', $copy->getDetails());
        self::assertCount(1, $copy->getProgrammeYears());
        self::assertNull($copy->getStudent());
        self::assertSame(TrainingPositionState::DRAFT, $copy->getState());
    }

    public function testStaysOfAPastYearAreReadOnlyEvenForAdmins(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $oldYear = (new AcademicYear())->setName('2023-2024')->setEducationalCentre($centre);
        $stay    = $this->makeStay('Estancia antigua', $oldYear, $programme);
        $company = $this->makeCompany($centre);
        $wc      = $this->makeWorkcenter($company);
        $pos     = $this->makePosition($stay, $wc);
        $this->persist($admin, $centre, $year, $oldYear, $family, $programme, $stay, $company, $wc, $pos);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        // Se abre el curso histórico desde el selector de curso.
        $crawler = $this->client->request('GET', '/curso/año');
        $token   = $crawler->filter('form[action*="' . $oldYear->getId()->toRfc4122() . '"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/curso/año/' . $oldYear->getId()->toRfc4122(), ['_token' => $token]);

        $stayId = $stay->getId()->toRfc4122();
        $posId  = $pos->getId()->toRfc4122();

        // Se puede consultar, sin botones de edición.
        $crawler = $this->client->request('GET', '/estancias/' . $stayId);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href$="/editar"]'));
        self::assertCount(0, $crawler->filter('a[href$="/nuevo-puesto"]'));

        // Pero ninguna acción que escriba.
        foreach (['/editar', '/nuevo-puesto', '/copiar-puestos', '/estudiantes', '/puesto/' . $posId . '/editar'] as $suffix) {
            $this->client->request('GET', '/estancias/' . $stayId . $suffix);
            self::assertResponseStatusCodeSame(403, 'GET ' . $suffix);
        }
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $posId . '/duplicar', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/estancias/' . $stayId . '/eliminar', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testDuplicatePositionSeveralTimesCreatesEveryCopyAndReturnsToTheStay(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/estancias/' . $stayId);
        $token   = $crawler->filter('form[action*="/puesto/' . $positionId . '/duplicar"] [name="_token"]')->first()->attr('value');

        // Más de 20 copias se recortan a 20.
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/duplicar', ['_token' => $token, 'copies' => '99']);

        self::assertResponseRedirects('/estancias/' . $stayId);
        $this->em->clear();
        self::assertCount(21, $this->em->getRepository(TrainingPosition::class)->findAll());
    }

    public function testCopyPositionsFromAnotherStayOfTheSameYear(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $source     = $this->makeStay('Estancia DAW marzo', $year, $programme);
        $target     = $this->makeStay('Estancia DAW mayo', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $level      = $this->level($programme);
        $position   = $this->makePosition($source, $workcenter);
        $position->setDetails('Desarrollo web')->addProgrammeYear($level);
        $this->persist($admin, $centre, $year, $family, $programme, $source, $target, $company, $workcenter, $level, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $targetId = $target->getId()->toRfc4122();
        $sourceId = $source->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/estancias/' . $targetId . '/copiar-puestos?origen=' . $sourceId);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="positions[]"]'));
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $targetId . '/copiar-puestos', [
            '_token'    => $token,
            'source'    => $sourceId,
            'positions' => [$position->getId()->toRfc4122()],
        ]);

        self::assertResponseRedirects('/estancias/' . $targetId);
        $this->em->clear();
        $copies = $this->em->getRepository(TrainingPosition::class)->findBy(['stay' => $target->getId()]);
        self::assertCount(1, $copies);
        self::assertSame('Desarrollo web', $copies[0]->getDetails());
        self::assertCount(1, $copies[0]->getProgrammeYears());
        self::assertNull($copies[0]->getStudent());
    }

    public function testCopyPositionsWithNothingSelectedExplainsIt(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $source     = $this->makeStay('Estancia DAW marzo', $year, $programme);
        $target     = $this->makeStay('Estancia DAW mayo', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $source, $target);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/estancias/' . $target->getId()->toRfc4122() . '/copiar-puestos');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Elige la estancia de origen');
        self::assertCount(0, $crawler->filter('input[name="positions[]"]'));
    }

    public function testDuplicatePositionWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/duplicar', ['_token' => 'token-invalido']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testDuplicatePositionDeniesTeacherWithoutPermission(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $teacher    = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position, $teacher);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/duplicar', ['_token' => 'any']);

        self::assertResponseStatusCodeSame(403);
    }

    // ── edit position ─────────────────────────────────────────────────────────

    public function testEditPositionGetRendersForm(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main form');
    }

    public function testEditPositionPostSavesDetailsAndRedirectsToShow(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'        => $token,
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'details'       => 'Observaciones nuevas',
            'state'         => 'DRAFT',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias/' . $stayId, (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        $updated = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertSame('Observaciones nuevas', $updated->getDetails());
    }

    public function testEditPositionInTheSidePanelHasNoMenusAndSaysWhenItIsSaved(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $url     = '/estancias/' . $stay->getId()->toRfc4122() . '/puesto/' . $position->getId()->toRfc4122() . '/editar?panel=1';
        $crawler = $this->client->request('GET', $url);
        self::assertSelectorExists('[data-panel="content"] [data-panel-close]');
        self::assertSelectorNotExists('aside, header');

        $fields = [
            '_token'             => $crawler->filter('[name="_token"]')->first()->attr('value'),
            'workcenter_id'      => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [],
            'details'            => 'Desde el panel',
            'state'              => 'DRAFT',
        ];
        $this->client->request('POST', $url, $fields);
        self::assertSelectorExists('[data-panel="content"] [role="alert"]', 'los errores se corrigen en el propio panel');

        $this->client->request('POST', $url, ['programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()]] + $fields);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-panel="saved"]', 'actualizado correctamente');
        $this->client->request('GET', '/estancias');
        self::assertSelectorTextNotContains('main', 'actualizado correctamente', 'el aviso no se queda para la página siguiente');
    }

    public function testEditPositionPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token' => 'token-invalido',
            'state'  => 'DRAFT',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditPositionWithStaleVersionShowsConflictAndDoesNotPersist(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        // Versión obsoleta (otra persona ya guardó): avisa en línea sin redirigir,
        // conserva lo tecleado y no sobrescribe la versión vigente.
        $crawler = $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'        => $token,
            'version'       => '0',
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'details'       => 'Cambio que no debe guardarse',
            'state'         => 'DRAFT',
        ]);

        self::assertResponseIsSuccessful();
        // El aviso de conflicto se muestra en línea.
        self::assertGreaterThanOrEqual(1, $crawler->filter('[role="alert"]')->count());
        self::assertStringContainsString('conflicto', (string) $this->client->getResponse()->getContent());
        // Lo tecleado se conserva en el formulario reenviado.
        self::assertStringContainsString('Cambio que no debe guardarse', (string) $this->client->getResponse()->getContent());

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertNull($reloaded->getDetails());
        self::assertSame(1, $reloaded->getVersion());
    }

    public function testEditPositionIncrementsVersionOnSave(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        self::assertSame(1, $position->getVersion());
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');
        $version    = $crawler->filter('[name="version"]')->first()->attr('value');
        self::assertSame('1', $version);

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'        => $token,
            'version'       => $version,
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'details'       => 'Observaciones nuevas',
            'state'         => 'DRAFT',
        ]);

        self::assertResponseRedirects();
        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertSame('Observaciones nuevas', $reloaded->getDetails());
        self::assertSame(2, $reloaded->getVersion());
    }

    public function testEditPositionPublishesStayChange(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->collectingHub()->updates = [];
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'        => $token,
            'version'       => '1',
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'details'       => 'Observaciones nuevas',
            'state'         => 'DRAFT',
        ]);

        self::assertResponseRedirects();
        $topics = array_merge([], ...array_map(
            static fn ($u) => $u->getTopics(),
            $this->collectingHub()->updates,
        ));
        self::assertContains('stay/' . $stayId, $topics);
    }

    public function testShowSetsMercureAuthorizationCookieAndMountsController(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $cookie = $this->client->getResponse()->headers->getCookies();
        $names  = array_map(static fn ($c) => $c->getName(), $cookie);
        self::assertContains('mercureAuthorization', $names);
        self::assertStringContainsString('data-controller="mercure-sync ', $this->getStreamedContent());
    }

    public function testEditPositionStateNonDraftRequiresTutors(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        // PENDING state without academic tutor or workplace mentor → error
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'        => $token,
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'state'         => 'PENDING',
            // no academic_tutor_id, no workplace_mentor_id
        ]);

        self::assertResponseIsSuccessful(); // permanece en el formulario

        // El estado NO debe haber cambiado: la guarda del workflow lo bloquea.
        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertSame(TrainingPositionState::DRAFT, $reloaded->getState());
    }

    public function testEditPositionTransitionsToPendingWithBothTutors(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $tutor      = $this->makeTeacher('tutora.ok')->setEmail('tutora.ok@test.local');
        $year->addTeacher($tutor);
        $worker     = new \App\Entity\Worker(new PersonName('Maria', 'Garcia'));
        $worker->setNationalIdNumber('12345678A');
        $company->addWorker($worker);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position, $tutor, $worker);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'              => $token,
            'workcenter_id'       => $workcenter->getId()->toRfc4122(),
            'programme_year_ids'  => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'academic_tutor_id'   => $tutor->getId()->toRfc4122(),
            'workplace_mentor_id' => $worker->getId()->toRfc4122(),
            'state'               => 'PENDING',
        ]);

        self::assertResponseRedirects();

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertSame(TrainingPositionState::PENDING, $reloaded->getState());
    }

    public function testEditPositionSignedRequiresDoneState(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        // signed = true but state = DRAFT → error
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'        => $token,
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'state'         => 'DRAFT',
            'signed'        => '1',
        ]);

        self::assertResponseIsSuccessful(); // permanece en el formulario
    }

    public function testEditPositionLocksAssignmentFieldsWhenNotDraft(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay        = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company     = $this->makeCompany($centre);
        $workcenter  = $this->makeWorkcenter($company);
        $workcenter2 = $this->makeWorkcenter($company, 'Delegación B');
        $position    = $this->makePosition($stay, $workcenter);
        $position->setState(TrainingPositionState::PENDING)->addProgrammeYear($this->level($programme));
        $tutor  = $this->makeAdmin('admin.2');
        $position->setAcademicTutor($tutor);
        // Set a worker as workplace mentor
        $worker = new \App\Entity\Worker(new PersonName('Maria', 'Garcia'));
        $worker->setNationalIdNumber('12345678A');
        $company->addWorker($worker);
        $position->setWorkplaceMentor($worker);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $workcenter2, $tutor, $worker, $position);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        // Attempt to change workcenter to workcenter2 — locked because state is PENDING
        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'               => $token,
            'workcenter_id'        => $workcenter2->getId()->toRfc4122(),
            'state'                => 'PENDING',
            'academic_tutor_id'    => $tutor->getId()->toRfc4122(),
            'workplace_mentor_id'  => $worker->getId()->toRfc4122(),
        ]);

        self::assertResponseRedirects();

        // The workcenter must NOT have changed (assignment locked)
        $this->em->clear();
        $updated = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertSame($workcenter->getId()->toRfc4122(), $updated->getWorkcenter()->getId()->toRfc4122());
    }

    // ── manage students ───────────────────────────────────────────────────────

    public function testManageStudentsGetRendersForm(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $level, $group, $student);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/estudiantes');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main form');
    }

    public function testManageStudentsPostAddsStudentAndRedirectsToShow(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $level, $group, $student);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId    = $stay->getId()->toRfc4122();
        $studentId = $student->getId()->toRfc4122();
        $crawler   = $this->client->request('GET', '/estancias/' . $stayId . '/estudiantes');
        $token     = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/estudiantes', [
            '_token'      => $token,
            'student_ids' => [$studentId],
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/estancias/' . $stayId, (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        $updated = $this->em->find(Stay::class, $stay->getId());
        self::assertCount(1, $updated->getStudents());
    }

    public function testManageStudentsPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId = $stay->getId()->toRfc4122();
        $this->client->request('POST', '/estancias/' . $stayId . '/estudiantes', [
            '_token' => 'token-invalido',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    // ── canManagePositions: acceso por rol ────────────────────────────────────

    public function testCentreAdminCanAccessEditPosition(): void
    {
        $centreAdmin = $this->makeTeacher('centre.admin');
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $this->persist($globalAdmin, $centreAdmin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position);
        $centre->setActiveAcademicYear($year);
        $centre->addAdmin($centreAdmin);
        $this->flush();
        $this->loginAs($centreAdmin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');

        self::assertResponseIsSuccessful();
    }

    // ── new: control de acceso por coordinador ────────────────────────────────

    public function testNewDeniedToUnrelatedTeacher(): void
    {
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $teacher = $this->makeTeacher('unrelated.teacher');
        $this->persist($globalAdmin, $teacher, $centre, $year, $family, $programme);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/nueva');

        self::assertResponseStatusCodeSame(403);
    }

    public function testNewGrantedToCoordinator(): void
    {
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $coordinator = $this->makeTeacher('coord.new.1');
        $this->persist($globalAdmin, $coordinator, $centre, $year, $family, $programme);
        $this->coordinate($programme, $coordinator);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($coordinator, $centre);

        $this->client->request('GET', '/estancias/nueva');

        self::assertResponseIsSuccessful();
    }

    public function testNewCoordinatorSeesEveryProgrammeToBuildSharedStays(): void
    {
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $otherProg   = (new Programme())->setName('DAM')->setProfessionalFamily($family)->setAcademicYear($year);
        $otherLevel  = (new ProgrammeYear())->setName('Primer curso DAM')->setProgramme($otherProg);
        $coordinator = $this->makeTeacher('coord.filter');
        $this->persist($globalAdmin, $coordinator, $centre, $year, $family, $programme, $otherProg, $otherLevel);
        $this->coordinate($programme, $coordinator);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($coordinator, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');

        self::assertResponseIsSuccessful();
        $options = $crawler->filter('option[value="' . $this->level($programme)->getId()->toRfc4122() . '"]');
        self::assertCount(1, $options, 'El coordinador debe ver los niveles de su propia enseñanza');
        $otherOptions = $crawler->filter('option[value="' . $otherLevel->getId()->toRfc4122() . '"]');
        self::assertCount(1, $otherOptions, 'Una estancia puede reunir enseñanzas de otras coordinaciones');
    }

    public function testNewAdminSeesAllProgrammes(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $otherProg  = (new Programme())->setName('DAM')->setProfessionalFamily($family)->setAcademicYear($year);
        $otherLevel = (new ProgrammeYear())->setName('Primer curso DAM')->setProgramme($otherProg);
        $this->persist($admin, $centre, $year, $family, $programme, $otherProg, $otherLevel);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');

        self::assertResponseIsSuccessful();
        $options = $crawler->filter('option[value="' . $this->level($programme)->getId()->toRfc4122() . '"]');
        self::assertCount(1, $options);
        $otherOptions = $crawler->filter('option[value="' . $otherLevel->getId()->toRfc4122() . '"]');
        self::assertCount(1, $otherOptions);
    }

    public function testNewPostCoordinatorCannotCreateStayForOtherProgramme(): void
    {
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $otherProg   = (new Programme())->setName('DAM')->setProfessionalFamily($family)->setAcademicYear($year);
        $otherLevel  = (new ProgrammeYear())->setName('Primer curso DAM')->setProgramme($otherProg);
        $coordinator = $this->makeTeacher('coord.post.403');
        $this->persist($globalAdmin, $coordinator, $centre, $year, $family, $programme, $otherProg, $otherLevel);
        $this->coordinate($programme, $coordinator);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($coordinator, $centre);

        $crawler = $this->client->request('GET', '/estancias/nueva');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/nueva', [
            '_token'        => $token,
            'name'          => 'Estancia Intrusa',
            'programme_year_ids' => [$otherLevel->getId()->toRfc4122()],
            'start_date'   => '2025-03-01',
            'end_date'     => '2025-06-30',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testProgrammeCoordinatorCanAccessEditStay(): void
    {
        $coordinator = $this->makeTeacher('coordinator.1');
        [$globalAdmin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($globalAdmin, $coordinator, $centre, $year, $family, $programme, $stay);
        $this->coordinate($programme, $coordinator);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($coordinator, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
    }

    // ── export ────────────────────────────────────────────────────────────────

    public function testExportReturnsXlsxWithPositionData(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $stay->addStudent($student);
        $position->setStudent($student);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position, $level, $group, $student);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/exportar');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        self::assertStringContainsString('.xlsx', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $values = $this->parseXlsxResponse();
        self::assertContains('Empresa Test S.L.', $values);
        self::assertNotContains('2024-001', $values, 'el NIE solo se muestra en la ficha del estudiante');
    }

    /** @return list<string> all non-empty cell values from the first sheet */
    private function parseXlsxResponse(): array
    {
        $tmpFile = sys_get_temp_dir() . '/' . uniqid('nexo_test_xlsx_', true) . '.xlsx';
        file_put_contents($tmpFile, $this->getStreamedContent());

        try {
            $reader = new \OpenSpout\Reader\XLSX\Reader();
            $reader->open($tmpFile);
            $values = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    foreach ($row->cells as $cell) {
                        $v = $cell->getValue();
                        if ($v !== '' && $v !== null) {
                            $values[] = (string) $v;
                        }
                    }
                }
                break;
            }
            $reader->close();
        } finally {
            @unlink($tmpFile);
        }

        return $values;
    }

    public function testExportDeniedToUnrelatedTeacher(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $teacher = $this->makeTeacher('unrelated.teacher');
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $teacher, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/exportar');

        self::assertResponseStatusCodeSame(403);
    }

    public function testExportReturns404ForStayOfInactiveYear(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $oldYear   = (new AcademicYear())->setName('2023-2024')->setEducationalCentre($centre);
        $oldFamily = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($oldYear);
        $oldProg   = (new Programme())->setName('DAW')->setProfessionalFamily($oldFamily)->setAcademicYear($oldYear);
        $oldStay   = $this->makeStay('Estancia antigua', $oldYear, $oldProg);
        $this->persist($admin, $centre, $year, $family, $programme, $oldYear, $oldFamily, $oldProg, $oldStay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $oldStay->getId()->toRfc4122() . '/exportar');

        self::assertResponseStatusCodeSame(404);
    }

    // ── PDF report ──────────────────────────────────────────────────────────────

    public function testReportReturnsPdfForManager(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $stay->addStudent($student);
        $position->setStudent($student);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position, $level, $group, $student);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/informe');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        $pdf = (string) $this->client->getInternalResponse()->getContent();
        self::assertStringStartsWith('%PDF', $pdf);
        // La tipografía del informe es Source Sans Pro (incrustada), no la DejaVu Sans por defecto de mPDF.
        self::assertStringContainsString('SourceSansPro', $pdf);
        self::assertStringNotContainsString('DejaVuSans', $pdf);
    }

    public function testReportDeniedToUnrelatedTeacher(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $teacher = $this->makeTeacher('unrelated.teacher');
        $stay    = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $this->persist($admin, $teacher, $centre, $year, $family, $programme, $stay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/estancias/' . $stay->getId()->toRfc4122() . '/informe');

        self::assertResponseStatusCodeSame(403);
    }

    public function testReportReturns404ForStayOfInactiveYear(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $oldYear   = (new AcademicYear())->setName('2023-2024')->setEducationalCentre($centre);
        $oldFamily = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($oldYear);
        $oldProg   = (new Programme())->setName('DAW')->setProfessionalFamily($oldFamily)->setAcademicYear($oldYear);
        $oldStay   = $this->makeStay('Estancia antigua', $oldYear, $oldProg);
        $this->persist($admin, $centre, $year, $family, $programme, $oldYear, $oldFamily, $oldProg, $oldStay);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/estancias/' . $oldStay->getId()->toRfc4122() . '/informe');

        self::assertResponseStatusCodeSame(404);
    }

    public function testReportTemplateShowsCompanyExtrasAndMentorId(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre)
            ->setRepresentativeFirstName('Carmen')
            ->setRepresentativeLastName('Serrano')
            ->setRepresentativeNationalId('99999999R')
            ->setRepresentativeRole('Administradora');
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $mentor     = (new Worker(new PersonName('Luis', 'Prieto')))->setNationalIdNumber('11111111H')->setEducationalCentre($centre);
        $position->setWorkplaceMentor($mentor);
        [$level, $group, $student] = $this->makeGroupWithStudent($programme);
        $stay->addStudent($student);
        $position->setStudent($student);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $mentor, $position, $level, $group, $student);
        $centre->setActiveAcademicYear($year);
        $this->flush();

        $html = self::getContainer()->get('twig')->render('pdf/stay_report.html.twig', [
            'stay'                 => $stay,
            'centre'               => $centre,
            'academic_year'        => $year,
            'stats'                => [],
            'by_group'             => [['group' => $group, 'students' => [$student]]],
            'ungrouped_students'   => [],
            'student_position_map' => [$student->getId()->toRfc4122() => $position],
            'unassigned_positions' => [],
        ]);

        // Columna Empresa: CIF + representante (nombre/DNI/cargo)
        self::assertStringContainsString('B12345678', $html);
        self::assertStringContainsString('Serrano, Carmen', $html);
        self::assertStringContainsString('99999999R', $html);
        self::assertStringContainsString('Administradora', $html);
        // Columna Tutor/a dual de empresa: DNI del mentor
        self::assertStringContainsString('11111111H', $html);
    }

    // ── email notifications ───────────────────────────────────────────────────

    public function testEditPositionAssigningTutorSendsEmail(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $tutor      = $this->makeTeacher('tutora.notif')->setEmail('tutora@test.local');
        $year->addTeacher($tutor);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position, $tutor);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'            => $token,
            'workcenter_id'     => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'academic_tutor_id' => $tutor->getId()->toRfc4122(),
            'state'             => 'DRAFT',
        ]);

        self::assertResponseRedirects();
        self::assertEmailCount(1);

        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'to', 'tutora@test.local');
    }

    public function testEditPositionKeepingSameTutorSendsNoEmail(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $position   = $this->makePosition($stay, $workcenter);
        $tutor      = $this->makeTeacher('tutora.notif')->setEmail('tutora@test.local');
        $year->addTeacher($tutor);
        $position->setAcademicTutor($tutor);
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $position, $tutor);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId     = $stay->getId()->toRfc4122();
        $positionId = $position->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/puesto/' . $positionId . '/editar', [
            '_token'            => $token,
            'workcenter_id'     => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'academic_tutor_id' => $tutor->getId()->toRfc4122(),
            'state'             => 'DRAFT',
        ]);

        self::assertResponseRedirects();
        self::assertEmailCount(0);
    }

    public function testNewPositionNotifiesLiaisonWithEmail(): void
    {
        [$admin, $centre, $year, $family, $programme] = $this->makeFullContext();
        $stay       = $this->makeStay('Estancia DAW 2025', $year, $programme);
        $company    = $this->makeCompany($centre);
        $workcenter = $this->makeWorkcenter($company);
        $liaison    = $this->makeTeacher('liaison.notif')->setEmail('enlace@test.local');
        $this->persist($admin, $centre, $year, $family, $programme, $stay, $company, $workcenter, $liaison);
        $company->addLiaison($liaison);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin, $centre);

        $stayId  = $stay->getId()->toRfc4122();
        $crawler = $this->client->request('GET', '/estancias/' . $stayId . '/nuevo-puesto');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/estancias/' . $stayId . '/nuevo-puesto', [
            '_token'        => $token,
            'workcenter_id' => $workcenter->getId()->toRfc4122(),
            'programme_year_ids' => [$programme->getProgrammeYears()->first()->getId()->toRfc4122()],
            'count'         => '2',
            'details'       => '',
        ]);

        self::assertResponseRedirects();
        self::assertEmailCount(1);

        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'to', 'enlace@test.local');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function collectingHub(): CollectingHub
    {
        /** @var CollectingHub $hub */
        $hub = self::getContainer()->get(CollectingHub::class);

        return $hub;
    }

    private function makeTeacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Test', 'Teacher')))->setUsername($username);
    }

    private function makeAdmin(string $username): Teacher
    {
        return (new Teacher(new PersonName('Admin', 'User')))->setUsername($username)->setAdmin(true);
    }

    /** @return array{0: Teacher, 1: EducationalCentre, 2: AcademicYear} */
    private function makeAdminCentreYear(): array
    {
        $admin  = $this->makeAdmin('admin.1');
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES Test')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2024-2025')->setEducationalCentre($centre);

        return [$admin, $centre, $year];
    }

    /** @return array{0: Teacher, 1: EducationalCentre, 2: AcademicYear, 3: ProfessionalFamily, 4: Programme} */
    private function makeFullContext(): array
    {
        [$admin, $centre, $year] = $this->makeAdminCentreYear();
        $family    = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($year);
        $programme = (new Programme())->setName('DAW')->setProfessionalFamily($family)->setAcademicYear($year);
        // Las estancias y la coordinación se componen de niveles: toda enseñanza de prueba tiene el nivel «Primer curso».
        $this->em->persist((new ProgrammeYear())->setName('Primer curso')->setProgramme($programme));

        return [$admin, $centre, $year, $family, $programme];
    }

    /** El nivel de ese nombre de la enseñanza (el de la estancia, si ya existe) o uno nuevo. */
    private function level(Programme $programme, string $name = 'Primer curso'): ProgrammeYear
    {
        foreach ($programme->getProgrammeYears() as $existing) {
            if ($existing->getName() === $name) {
                return $existing;
            }
        }

        return (new ProgrammeYear())->setName($name)->setProgramme($programme);
    }

    /** La coordinación vive en los niveles: si la enseñanza no tiene ninguno, se le da uno antes de asignarla. */
    private function coordinate(Programme $programme, Teacher $teacher): void
    {
        if ($programme->getProgrammeYears()->isEmpty()) {
            $this->em->persist((new ProgrammeYear())->setName('1.º ' . $programme->getName())->setProgramme($programme));
        }
        $programme->addCoordinator($teacher);
    }

    private function makeStay(string $name, AcademicYear $year, Programme $programme): Stay
    {
        // Las estancias se componen de niveles: la enseñanza de prueba tiene uno si aún no lo tenía.
        if ($programme->getProgrammeYears()->isEmpty()) {
            $this->em->persist((new ProgrammeYear())->setName('1.º ' . $programme->getName())->setProgramme($programme));
        }

        $stay = new Stay();
        $stay->setName($name)
             ->setAcademicYear($year)
             ->addProgramme($programme)
             ->setStartDate(new \DateTimeImmutable('2025-03-01'))
             ->setEndDate(new \DateTimeImmutable('2025-06-30'));

        return $stay;
    }

    private function makeCompany(EducationalCentre $centre): Company
    {
        return (new Company())->setName('Empresa Test S.L.')->setVatNumber('B12345678')->setCity('Sevilla')->setEducationalCentre($centre);
    }

    private function makeWorkcenter(Company $company, string $name = 'Centro de Trabajo Principal'): Workcenter
    {
        return (new Workcenter())->setName($name)->setCity('Sevilla')->setCompany($company);
    }

    private function makePosition(Stay $stay, Workcenter $workcenter): TrainingPosition
    {
        $position = new TrainingPosition();
        $position->setStay($stay)->setWorkcenter($workcenter);

        return $position;
    }

    /** @return array{0: ProgrammeYear, 1: Group, 2: Student} */
    private function makeGroupWithStudent(Programme $programme): array
    {
        $level   = $this->level($programme);
        $group   = (new Group())->setName('DAW1A')->setProgrammeYear($level);
        $student = (new Student(new PersonName('Ana', 'Martinez')))->setStudentId('2024-001');
        $group->addStudent($student);

        return [$level, $group, $student];
    }
}
