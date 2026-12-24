<?php

declare(strict_types=1);

namespace App\Tests\Integration\Component;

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
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

class StayDetailComponentTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    public function testAssignPositionShowsToast(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('assignPosition', [
            'studentId'  => $student->getId()->toRfc4122(),
            'positionId' => $position->getId()->toRfc4122(),
        ]);

        $html = (string) $component->render();
        self::assertStringContainsString('Puesto asignado a Ana Martinez.', $html);

        $this->em->clear();
        $updated = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertNotNull($updated->getStudent());
    }

    public function testAssigningASecondPositionToTheSameStudentIsRejectedWithoutError(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $second = (new TrainingPosition())->setStay($stay)->setWorkcenter($position->getWorkcenter());
        $this->persist($second);
        $firstId  = $position->getId();
        $secondId = $second->getId();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('assignPosition', [
            'studentId'  => $student->getId()->toRfc4122(),
            'positionId' => $firstId->toRfc4122(),
        ]);
        // Segunda asignación del mismo alumno (p. ej. dos cambios rápidos agrupados en un lote):
        // antes provocaba una violación de la restricción única (error 500).
        $component->call('assignPosition', [
            'studentId'  => $student->getId()->toRfc4122(),
            'positionId' => $secondId->toRfc4122(),
        ]);

        self::assertStringContainsString('Ana Martinez ya tiene un puesto asignado en esta estancia.', (string) $component->render());

        $this->em->clear();
        self::assertNotNull($this->em->find(TrainingPosition::class, $firstId)->getStudent());
        self::assertNull($this->em->find(TrainingPosition::class, $secondId)->getStudent());
    }

    public function testAssigningAnAlreadyTakenPositionShowsMessage(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $other = (new Student(new PersonName('Luis', 'Perez')))->setStudentId('2024-002');
        $stay->addStudent($other);
        $this->persist($other);
        $position->setStudent($other);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('assignPosition', [
            'studentId'  => $student->getId()->toRfc4122(),
            'positionId' => $position->getId()->toRfc4122(),
        ]);

        self::assertStringContainsString('Ese puesto ya no está disponible', (string) $component->render());
    }

    public function testSetAcademicTutorShowsToast(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $tutor = (new Teacher(new PersonName('Luisa', 'Gomez')))->setUsername('tutor.1');
        $position->setStudent($student);
        $stay->getAcademicYear()->addTeacher($tutor);
        $this->persist($tutor);

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('setAcademicTutor', [
            'positionId' => $position->getId()->toRfc4122(),
            'teacherId'  => $tutor->getId()->toRfc4122(),
        ]);

        $html = (string) $component->render();
        self::assertStringContainsString('Tutoría dual docente asignada a Luisa Gomez.', $html);
    }

    public function testUnassignPositionShowsToast(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('unassignPosition', [
            'positionId' => $position->getId()->toRfc4122(),
        ]);

        $html = (string) $component->render();
        self::assertStringContainsString('Puesto de Ana Martinez liberado.', $html);
    }

    public function testNonManagerCannotAssignPosition(): void
    {
        [, $stay, $student, $position] = $this->makeScenario();
        $positionId = $position->getId();

        // A teacher with no relationship to the stay's programme/centre.
        $outsider = (new Teacher(new PersonName('Sin', 'Permisos')))->setUsername('outsider.1');
        $this->persist($outsider);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($outsider);

        // The denied action raises AccessDeniedException server-side, which the
        // firewall turns into a redirect; the live harness reports that as a
        // LogicException. The substantive guarantee is that nothing was assigned.
        try {
            $component->call('assignPosition', [
                'studentId'  => $student->getId()->toRfc4122(),
                'positionId' => $positionId->toRfc4122(),
            ]);
            self::fail('Expected the action to be denied.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('redirected', $e->getMessage());
        }

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $positionId);
        self::assertNull($reloaded->getStudent());
    }

    public function testAssignIgnoresPositionFromAnotherStay(): void
    {
        [$admin, $stay, $student] = $this->makeScenario();

        // A second stay in a different programme with its own position.
        $year     = $stay->getAcademicYear();
        $otherFam = (new ProfessionalFamily())->setName('Sanidad')->setAcademicYear($year);
        $otherProg = (new Programme())->setName('Enfermería')->setProfessionalFamily($otherFam)->setAcademicYear($year);
        $otherStay = (new Stay())
            ->setName('Estancia ENF 2025')
            ->setAcademicYear($year)
            ->addProgramme($otherProg)
            ->setStartDate(new \DateTimeImmutable('-30 days'))
            ->setEndDate(new \DateTimeImmutable('+30 days'));
        $company    = (new Company())->setName('Clínica X')->setVatNumber('B99999999')->setCity('Sevilla')
            ->setEducationalCentre($year->getEducationalCentre());
        $workcenter = (new Workcenter())->setName('Sede Clínica')->setCity('Sevilla')->setCompany($company);
        $foreign    = (new TrainingPosition())->setStay($otherStay)->setWorkcenter($workcenter);
        $this->persist($otherFam, $otherProg, $otherStay, $company, $workcenter, $foreign);
        $this->flush();
        $foreignId = $foreign->getId();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('assignPosition', [
            'studentId'  => $student->getId()->toRfc4122(),
            'positionId' => $foreignId->toRfc4122(),
        ]);

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $foreignId);
        self::assertNull($reloaded->getStudent());
    }

    public function testAssignIgnoresAlreadyAssignedPosition(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();

        // Pre-assign the position to another enrolled student.
        $other = (new Student(new PersonName('Beatriz', 'Lopez')))->setStudentId('2024-002');
        $stay->addStudent($other);
        $position->setStudent($other);
        $this->persist($other);
        $this->flush();
        $positionId = $position->getId();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('assignPosition', [
            'studentId'  => $student->getId()->toRfc4122(),
            'positionId' => $positionId->toRfc4122(),
        ]);

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $positionId);
        // The occupant is unchanged: the second assignment was a no-op.
        self::assertSame($other->getId()->toRfc4122(), $reloaded->getStudent()?->getId()->toRfc4122());
    }

    public function testSetAcademicTutorWithUnknownTeacherIsNoop(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('setAcademicTutor', [
            'positionId' => $position->getId()->toRfc4122(),
            'teacherId'  => '00000000-0000-0000-0000-000000000000',
        ]);

        $html = (string) $component->render();
        self::assertStringNotContainsString('Tutoría dual docente asignada', $html);
    }

    public function testSetWorkplaceMentorShowsToast(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);

        $company = $position->getWorkcenter()->getCompany();
        $mentor  = (new Worker(new PersonName('Carlos', 'Tutor')))->setNationalIdNumber('12345678Z');
        $company->addWorker($mentor);
        $this->persist($mentor);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('setWorkplaceMentor', [
            'positionId' => $position->getId()->toRfc4122(),
            'workerId'   => $mentor->getId()->toRfc4122(),
        ]);

        $html = (string) $component->render();
        self::assertStringContainsString('Carlos Tutor', $html);

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertNotNull($reloaded->getWorkplaceMentor());
    }

    public function testManagerSeesUnassignedPositionsBlock(): void
    {
        [$admin, $stay] = $this->makeScenario();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        // The free position's workcenter only renders inside the
        // unassigned-positions block, which is reserved for managers/liaisons.
        $html = (string) $component->render();
        self::assertStringContainsString('Centro Principal', $html);
    }

    public function testGroupTeacherCannotSeeUnassignedPositionsBlock(): void
    {
        [, $stay, , , $group] = $this->makeScenario();

        $teacher = (new Teacher(new PersonName('Docente', 'Grupo')))->setUsername('docente.grupo');
        $group->addTeacher($teacher);
        $this->persist($teacher);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($teacher);

        $html = (string) $component->render();
        self::assertStringNotContainsString('Centro Principal', $html);
    }

    public function testDraftAssignedPositionWithoutMentorShowsMentorDropdown(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);

        $company = $position->getWorkcenter()->getCompany();
        $worker  = (new Worker(new PersonName('Carlos', 'Tutor')))->setNationalIdNumber('12345678Z');
        $company->addWorker($worker);
        $this->persist($worker);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $html = (string) $component->render();
        self::assertStringContainsString('setWorkplaceMentor', $html);
        self::assertStringContainsString('Tutor Carlos', $html);
    }

    public function testUnassignPositionClearsTutors(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);

        $tutor = (new Teacher(new PersonName('Docente', 'Tutor')))->setUsername('tutor.docente');
        $company = $position->getWorkcenter()->getCompany();
        $mentor  = (new Worker(new PersonName('Carlos', 'Tutor')))->setNationalIdNumber('12345678Z');
        $company->addWorker($mentor);
        $position->setAcademicTutor($tutor)->setWorkplaceMentor($mentor);
        $this->persist($tutor, $mentor);
        $this->flush();

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('unassignPosition', ['positionId' => $position->getId()->toRfc4122()]);

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertNull($reloaded->getStudent());
        self::assertNull($reloaded->getAcademicTutor());
        self::assertNull($reloaded->getWorkplaceMentor());
    }

    public function testMentorDropdownHiddenWhenCompanyHasNoWorkers(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);
        self::assertStringNotContainsString('setWorkplaceMentor', $html);
    }

    public function testMentorDropdownHiddenWhenMentorAlreadyAssigned(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);

        $company = $position->getWorkcenter()->getCompany();
        $mentor  = (new Worker(new PersonName('Carlos', 'Tutor')))->setNationalIdNumber('12345678Z');
        $company->addWorker($mentor);
        $position->setWorkplaceMentor($mentor);
        $this->persist($mentor);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);
        self::assertStringNotContainsString('setWorkplaceMentor', $html);
        self::assertStringContainsString('Carlos Tutor', $html);
    }

    public function testAcademicTutorDropdownShownWhenAssignedWithoutTutor(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);
        self::assertStringContainsString('setAcademicTutor', $html);
    }

    public function testAcademicTutorDropdownHiddenWhenTutorAlreadyAssigned(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);

        $tutor = (new Teacher(new PersonName('Docente', 'Tutor')))->setUsername('tutor.docente');
        $position->setAcademicTutor($tutor);
        $this->persist($tutor);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);
        self::assertStringNotContainsString('setAcademicTutor', $html);
        self::assertStringContainsString('Docente Tutor', $html);
    }

    public function testAssignPositionDropdownShownWhenCompatiblePositionAvailable(): void
    {
        [$admin, $stay] = $this->makeScenario();

        $html = $this->renderHtml($admin, $stay);
        self::assertStringContainsString('data-student-id', $html);
    }

    public function testAssignPositionDropdownHiddenWhenNoCompatiblePosition(): void
    {
        [$admin, $stay, $student, $position, $group] = $this->makeScenario();
        $position->setStudent($student);

        $other = (new Student(new PersonName('Beatriz', 'Lopez')))->setStudentId('2024-002');
        $group->addStudent($other);
        $stay->addStudent($other);
        $this->persist($other);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);
        self::assertStringNotContainsString('data-student-id', $html);
    }

    public function testAssignPositionPublishesStayChange(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();

        /** @var CollectingHub $hub */
        $hub = self::getContainer()->get(CollectingHub::class);
        $hub->updates = [];

        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        $component->call('assignPosition', [
            'studentId'  => $student->getId()->toRfc4122(),
            'positionId' => $position->getId()->toRfc4122(),
        ]);

        $topics = array_merge([], ...array_map(static fn ($u) => $u->getTopics(), $hub->updates));
        self::assertContains('stay/' . $stay->getId()->toRfc4122(), $topics);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function testChangeStateWithoutTutorsIsRefusedAndExplainsWhat(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $this->flush();

        $component = $this->detail($admin, $stay);
        self::assertStringContainsString('Faltan los tutores', (string) $component->render());

        $component->call('changeState', ['positionId' => $position->getId()->toRfc4122(), 'state' => 'PENDING']);

        self::assertStringContainsString('hay que asignar el tutor dual docente y el de empresa', (string) $component->render());
        $this->em->clear();
        self::assertSame(TrainingPositionState::DRAFT, $this->em->find(TrainingPosition::class, $position->getId())->getState());
    }

    public function testStateAndSignatureCanBeChangedInlineAndUndone(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $tutor  = (new Teacher(new PersonName('Luisa', 'Gomez')))->setUsername('tutor.estado');
        $mentor = (new Worker(new PersonName('Carlos', 'Tutor')))->setNationalIdNumber('12345678Z');
        $this->em->persist($mentor);
        $position->getWorkcenter()->getCompany()->addWorker($mentor);
        $this->persist($tutor);
        $position->setAcademicTutor($tutor)->setWorkplaceMentor($mentor);
        $this->flush();
        $id = $position->getId();

        $component = $this->detail($admin, $stay);
        $component->call('changeState', ['positionId' => $id->toRfc4122(), 'state' => 'PENDING']);
        $component->call('changeState', ['positionId' => $id->toRfc4122(), 'state' => 'DONE']);
        $component->call('setSigned', ['positionId' => $id->toRfc4122(), 'signed' => true]);

        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $id);
        self::assertSame(TrainingPositionState::DONE, $reloaded->getState());
        self::assertTrue($reloaded->isSigned());
        self::assertStringContainsString('Deshacer', (string) $component->render());

        // Al volver a borrador se retira la firma; «Deshacer» la restaura.
        $component->call('changeState', ['positionId' => $id->toRfc4122(), 'state' => 'DRAFT']);
        $this->em->clear();
        $reloaded = $this->em->find(TrainingPosition::class, $id);
        self::assertSame(TrainingPositionState::DRAFT, $reloaded->getState());
        self::assertFalse($reloaded->isSigned());

        $component->call('changeState', ['positionId' => $id->toRfc4122(), 'state' => 'DONE', 'signed' => true]);
        $this->em->clear();
        self::assertTrue($this->em->find(TrainingPosition::class, $id)->isSigned());
    }

    public function testSetSignedIgnoredUnlessRegistered(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $this->flush();

        $this->detail($admin, $stay)->call('setSigned', ['positionId' => $position->getId()->toRfc4122(), 'signed' => true]);

        $this->em->clear();
        self::assertFalse($this->em->find(TrainingPosition::class, $position->getId())->isSigned());
    }

    public function testBulkActionsApplyToEverySelectedPositionAndSkipTheRest(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $second = (new TrainingPosition())->setStay($stay)->setWorkcenter($position->getWorkcenter());
        $this->persist($second);
        $tutor = (new Teacher(new PersonName('Luisa', 'Gomez')))->setUsername('tutor.masivo');
        $stay->getAcademicYear()->addTeacher($tutor);
        $this->persist($tutor);
        $other = (new Student(new PersonName('Luis', 'Perez')))->setStudentId('2024-077');
        $stay->addStudent($other);
        $this->persist($other);
        $position->setStudent($student);
        $second->setStudent($other);
        $this->flush();
        $ids = [$position->getId()->toRfc4122(), $second->getId()->toRfc4122()];

        $component = $this->detail($admin, $stay);
        $component->call('bulk', ['op' => 'tutor', 'positionIds' => $ids, 'teacherId' => $tutor->getId()->toRfc4122()]);
        self::assertStringContainsString('2 puestos actualizados.', (string) $component->render());

        // Falta el tutor de empresa: ninguno puede pasar a Séneca y se cuentan como omitidos.
        $component->call('bulk', ['op' => 'pending', 'positionIds' => $ids]);
        self::assertStringContainsString('Ningún puesto actualizado y 2 omitidos', (string) $component->render());

        $this->em->clear();
        foreach ($ids as $id) {
            $reloaded = $this->em->find(TrainingPosition::class, $id);
            self::assertSame($tutor->getId()->toRfc4122(), $reloaded->getAcademicTutor()?->getId()->toRfc4122());
            self::assertSame(TrainingPositionState::DRAFT, $reloaded->getState());
        }
    }

    public function testBulkActionOffersUndoThatRestoresThePreviousTutors(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $previous = (new Teacher(new PersonName('Ana', 'Ruiz')))->setUsername('tutor.previo');
        $newTutor = (new Teacher(new PersonName('Luisa', 'Gomez')))->setUsername('tutor.nuevo');
        $stay->getAcademicYear()->addTeacher($previous)->addTeacher($newTutor);
        $this->persist($previous, $newTutor);
        $position->setStudent($student)->setAcademicTutor($previous);
        $this->flush();
        $positionId = $position->getId()->toRfc4122();

        $component = $this->detail($admin, $stay);
        $component->call('bulk', ['op' => 'tutor', 'positionIds' => [$positionId], 'teacherId' => $newTutor->getId()->toRfc4122()]);

        $html = (string) $component->render();
        self::assertStringContainsString('data-live-action-param="restoreBulk"', $html);
        $this->em->clear();
        self::assertSame($newTutor->getId()->toRfc4122(), $this->em->find(TrainingPosition::class, $position->getId())->getAcademicTutor()?->getId()->toRfc4122());

        $snapshot = json_encode([[
            'id' => $positionId, 'state' => 'DRAFT', 'signed' => false, 'tutor' => $previous->getId()->toRfc4122(),
        ]]);
        $component->call('restoreBulk', ['snapshot' => $snapshot]);

        $this->em->clear();
        self::assertSame($previous->getId()->toRfc4122(), $this->em->find(TrainingPosition::class, $position->getId())->getAcademicTutor()?->getId()->toRfc4122());
    }

    public function testUnassigningOffersUndoThatRestoresTheStudentAndTheirTutor(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $tutor = (new Teacher(new PersonName('Luisa', 'Gomez')))->setUsername('tutor.deshacer');
        $stay->getAcademicYear()->addTeacher($tutor);
        $this->persist($tutor);
        $position->setStudent($student)->setAcademicTutor($tutor);
        $this->flush();
        $positionId = $position->getId()->toRfc4122();
        $studentId  = $student->getId()->toRfc4122();
        $tutorId    = $tutor->getId()->toRfc4122();

        $component = $this->detail($admin, $stay);
        $component->call('unassignPosition', ['positionId' => $positionId]);

        $html = (string) $component->render();
        self::assertStringContainsString('Deshacer', $html);
        self::assertStringContainsString('data-live-action-param="restoreAssignment"', $html);
        $this->em->clear();
        self::assertNull($this->em->find(TrainingPosition::class, $position->getId())->getStudent());

        $component->call('restoreAssignment', [
            'positionId' => $positionId, 'studentId' => $studentId, 'tutorId' => $tutorId, 'mentorId' => '',
        ]);

        $this->em->clear();
        $restored = $this->em->find(TrainingPosition::class, $position->getId());
        self::assertSame($studentId, $restored->getStudent()?->getId()->toRfc4122());
        self::assertSame($tutorId, $restored->getAcademicTutor()?->getId()->toRfc4122());
    }

    public function testUndoDoesNothingIfTheStudentAlreadyHasAnotherPosition(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $other = (new TrainingPosition())->setStay($stay)->setWorkcenter($position->getWorkcenter());
        $this->persist($other);
        $other->setStudent($student);
        $this->flush();

        $this->detail($admin, $stay)->call('restoreAssignment', [
            'positionId' => $position->getId()->toRfc4122(), 'studentId' => $student->getId()->toRfc4122(),
        ]);

        $this->em->clear();
        self::assertNull($this->em->find(TrainingPosition::class, $position->getId())->getStudent());
    }

    public function testNothingCanBeChangedInAStayOfAPastYear(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $centre  = $stay->getAcademicYear()->getEducationalCentre();
        $current = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $this->persist($current);
        $centre->setActiveAcademicYear($current);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);
        self::assertStringNotContainsString('class="js-quick-toggle', $html);
        self::assertStringNotContainsString('data-bulk-select-target="row"', $html);

        $component = $this->detail($admin, $stay);
        foreach ([
            ['assignPosition', ['studentId' => $student->getId()->toRfc4122(), 'positionId' => $position->getId()->toRfc4122()]],
            ['changeState', ['positionId' => $position->getId()->toRfc4122(), 'state' => 'PENDING']],
        ] as [$action, $args]) {
            try {
                $component->call($action, $args);
                self::fail($action . ' debería denegarse en un curso histórico');
            } catch (\Symfony\Component\Security\Core\Exception\AccessDeniedException) {
                // esperado
            }
        }

        $this->em->clear();
        self::assertNull($this->em->find(TrainingPosition::class, $position->getId())->getStudent());
    }

    public function testAStayWithoutPositionsGuidesTowardsCreatingOrCopyingThem(): void
    {
        [$admin, $stay, , $position] = $this->makeScenario();
        $this->em->remove($position);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);

        self::assertStringContainsString('aún no tiene puestos formativos', $html);
        self::assertStringContainsString('/copiar-puestos', $html);
        self::assertStringNotContainsString('Todos los puestos tienen un estudiante asignado', $html);
    }

    public function testProgressSuggestsTheNextStepAsTheStayAdvances(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();

        self::assertStringContainsString('asignar puesto a 1 estudiante sin puesto', $this->renderHtml($admin, $stay));

        $positionId = $position->getId();
        $position->setStudent($student);
        $this->flush();
        $html = $this->renderHtml($admin, $stay);
        self::assertStringContainsString('asignar tutor a 1 puesto', $html);
        self::assertStringContainsString('data-filter="sin-tutor"', $html);

        // Tras cada render el gestor de entidades queda limpio: se vuelve a cargar el puesto.
        $position = $this->em->find(TrainingPosition::class, $positionId);
        $tutor    = (new Teacher(new PersonName('Luisa', 'Gomez')))->setUsername('tutor.progreso');
        $mentor   = (new Worker(new PersonName('Carlos', 'Tutor')))->setNationalIdNumber('12345678Z');
        $this->em->persist($mentor);
        $position->getWorkcenter()->getCompany()->addWorker($mentor);
        $this->persist($tutor);
        $position->setAcademicTutor($tutor)->setWorkplaceMentor($mentor);
        $this->flush();
        self::assertStringContainsString('pasar a Séneca 1 puesto ya completo', $this->renderHtml($admin, $stay));

        $position = $this->em->find(TrainingPosition::class, $positionId);
        $position->setState(TrainingPositionState::DONE)->setSigned(true);
        $this->flush();
        self::assertStringContainsString('todo el alumnado tiene su puesto registrado y firmado', $this->renderHtml($admin, $stay));
    }

    public function testRowsCarryTheFlagsUsedByTheQuickFilters(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $other = (new Student(new PersonName('Luis', 'Perez')))->setStudentId('2024-099');
        $stay->addStudent($other);
        $this->persist($other);
        $position->setStudent($student);
        $this->flush();

        $html = $this->renderHtml($admin, $stay);

        self::assertStringContainsString('data-flags="sin-puesto"', $html);
        self::assertStringContainsString('data-flags="sin-tutor sin-empresa "', $html);
        self::assertStringContainsString('data-filter="sin-firmar"', $html);
    }

    public function testPendingSignaturesTabCanSignSeveralPositionsAtOnce(): void
    {
        [$admin, $stay, $student, $position] = $this->makeScenario();
        $position->setStudent($student);
        $position->setState(TrainingPositionState::DONE);
        $this->flush();
        $id = $position->getId();

        $list = $this->createLiveComponent(
            'StayListComponent',
            ['centre' => $stay->getAcademicYear()->getEducationalCentre(), 'tab' => 'pending'],
            $this->client,
        )->actingAs($admin);
        $list->call('bulk', ['op' => 'sign', 'positionIds' => [$id->toRfc4122(), 'no-es-un-uuid']]);

        $html = (string) $list->render();
        self::assertStringContainsString('1 puesto actualizado', $html);
        self::assertMatchesRegularExpression('/data-controller="[^"]*bulk-select[^"]*"/', $html);
        self::assertMatchesRegularExpression('/data-controller="[^"]*filter-persist[^"]*"/', $html);
        $this->em->clear();
        self::assertTrue($this->em->find(TrainingPosition::class, $id)->isSigned());
    }

    private function detail(Teacher $user, Stay $stay): \Symfony\UX\LiveComponent\Test\TestLiveComponent
    {
        return $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($user);
    }

    private function renderHtml(Teacher $admin, Stay $stay): string
    {
        $component = $this->createLiveComponent(
            'StayDetailComponent',
            ['stayId' => $stay->getId()->toRfc4122()],
            $this->client,
        )->actingAs($admin);

        return (string) $component->render();
    }


    /** @return array{0: Teacher, 1: Stay, 2: Student, 3: TrainingPosition, 4: Group} */
    private function makeScenario(): array
    {
        $admin  = (new Teacher(new PersonName('Admin', 'User')))->setUsername('admin.1')->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES Test')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2024-2025')->setEducationalCentre($centre);

        $family    = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($year);
        $programme = (new Programme())->setName('DAW')->setProfessionalFamily($family)->setAcademicYear($year);
        $level     = (new ProgrammeYear())->setName('Primer curso')->setProgramme($programme);
        $group     = (new Group())->setName('DAW1A')->setProgrammeYear($level);

        $stay = (new Stay())
            ->setName('Estancia DAW 2025')
            ->setAcademicYear($year)
            ->addProgramme($programme)
            ->setStartDate(new \DateTimeImmutable('-30 days'))
            ->setEndDate(new \DateTimeImmutable('+30 days'));

        $company    = (new Company())->setName('Empresa Test S.L.')->setVatNumber('B12345678')->setCity('Sevilla')->setEducationalCentre($centre);
        $workcenter = (new Workcenter())->setName('Centro Principal')->setCity('Sevilla')->setCompany($company);
        $position   = (new TrainingPosition())->setStay($stay)->setWorkcenter($workcenter);
        $position->addProgrammeYear($level);

        $student = (new Student(new PersonName('Ana', 'Martinez')))->setStudentId('2024-001');
        $group->addStudent($student);
        $stay->addStudent($student);

        $this->persist($admin, $centre, $year, $family, $programme, $level, $group, $stay, $company, $workcenter, $position, $student);
        $centre->setActiveAcademicYear($year);
        $this->flush();

        return [$admin, $stay, $student, $position, $group];
    }
}
