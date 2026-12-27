<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\Company;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\PersonName;
use App\Entity\ProfessionalFamily;
use App\Entity\Programme;
use App\Entity\ProgrammeYear;
use App\Entity\Stay;
use App\Entity\StayTeacherHours;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Entity\TrainingPosition;
use App\Repository\StayTeacherHoursRepository;
use App\Repository\TeacherRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Service\AcademicYearRollover;
use App\Service\ImportOptions;
use App\Service\StayRealtimeNotifier;
use App\Service\SubstitutionItem;
use App\Service\TeacherReplacement;
use App\Service\TeacherReplacementException;
use App\Tests\Integration\RepositoryTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;

class TeacherReplacementTest extends RepositoryTestCase
{
    private TeacherReplacement $replacement;
    private EducationalCentre $centre;
    private AcademicYear $year;
    private ProfessionalFamily $family;
    private ProgrammeYear $level;
    private Group $group;
    private Company $company;
    private Stay $current;
    private Stay $finished;
    private Teacher $titular;
    private Teacher $substitute;
    private Teacher $other;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var TeacherReplacement $replacement */
        $replacement       = self::getContainer()->get(TeacherReplacement::class);
        $this->replacement = $replacement;

        $this->titular    = $this->teacher('Titular');
        $this->substitute = $this->teacher('Sustituta');
        $this->other      = $this->teacher('Otro');
        $this->centre     = (new EducationalCentre())->setCode('41000001')->setName('IES Inventado')->setCity('Sevilla');
        $this->year       = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $this->family     = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($this->year)->setHead($this->titular);
        $programme        = (new Programme())->setName('DAW')->setProfessionalFamily($this->family)->setAcademicYear($this->year);
        $this->level      = (new ProgrammeYear())->setName('2.º')->setProgramme($programme)->addCoordinator($this->titular);
        $this->group      = (new Group())->setName('2DAW A')->setProgrammeYear($this->level)->addTeacher($this->titular)->addTutor($this->titular);
        $this->company    = (new Company())->setName('Empresa')->setVatNumber('B00000000')->setCity('Sevilla')
            ->setEducationalCentre($this->centre)->addLiaison($this->titular);
        $this->current    = $this->stay('En curso', '-10 days', '+10 days');
        $this->finished   = $this->stay('Terminada', '-60 days', '-1 day');

        $this->persist(
            $this->titular, $this->substitute, $this->other, $this->centre, $this->year, $this->family, $programme,
            $this->level, $this->group, $this->company, $this->current, $this->finished,
        );
        foreach ([$this->titular, $this->substitute, $this->other] as $teacher) {
            $this->year->addTeacher($teacher);
        }
        $this->centre->setActiveAcademicYear($this->year)->addAdmin($this->titular);
        $this->flush();
    }

    public function testTheSubstituteSharesWhatIsPluralAndTakesOverWhatIsNot(): void
    {
        $running = $this->position($this->current, $this->titular);
        $done    = $this->position($this->finished, $this->titular);
        $foreign = $this->position($this->current, $this->other);

        $this->start();

        foreach ([$this->group->getTeachers(), $this->group->getTutors(), $this->level->getCoordinators(), $this->company->getLiaisons()] as $shared) {
            self::assertTrue($shared->contains($this->titular));
            self::assertTrue($shared->contains($this->substitute));
        }
        self::assertSame($this->substitute, $this->family->getHead());
        self::assertSame($this->substitute, $running->getAcademicTutor());
        self::assertSame($this->titular, $done->getAcademicTutor());
        self::assertSame($this->other, $foreign->getAcademicTutor());
        self::assertFalse($this->centre->getAdmins()->contains($this->substitute));
    }

    public function testEndingGivesBackWhatWasReceivedAndNothingElse(): void
    {
        $this->company->addLiaison($this->substitute); // ya lo tenía por su cuenta
        $received = $this->position($this->current, $this->titular);
        $moved    = $this->position($this->current, $this->titular);
        $finished = $this->position($this->current, $this->titular);
        $substitution = $this->start();

        $own = $this->position($this->current, $this->substitute);
        $moved->setAcademicTutor($this->other);
        $finished->setStay($this->finished); // como si la estancia hubiera acabado durante la sustitución
        $this->flush();

        $breakdown = $this->replacement->breakdown($substitution);
        self::assertSame(['coordinator', 'head', 'position', 'teacher', 'tutor'], self::kinds($breakdown['returned']));
        self::assertSame(['liaison', 'position', 'position'], self::kinds($breakdown['kept']));

        $this->replacement->end($substitution);
        $this->reload();

        self::assertFalse($substitution->isOpen());
        self::assertFalse($this->group->getTeachers()->contains($this->substitute));
        self::assertFalse($this->group->getTutors()->contains($this->substitute));
        self::assertFalse($this->level->getCoordinators()->contains($this->substitute));
        self::assertTrue($this->company->getLiaisons()->contains($this->substitute));
        self::assertTrue($this->group->getTutors()->contains($this->titular));
        self::assertSame($this->titular, $this->family->getHead());
        self::assertSame($this->titular, $received->getAcademicTutor());
        self::assertSame($this->other, $moved->getAcademicTutor());
        self::assertSame($this->substitute, $finished->getAcademicTutor());
        self::assertSame($this->substitute, $own->getAcademicTutor());
    }

    public function testDualHoursMoveAndComeBackWithLaterChanges(): void
    {
        $this->persist(
            new StayTeacherHours($this->current, $this->group, $this->titular, 6),
            new StayTeacherHours($this->current, $this->group, $this->substitute, 2),
            new StayTeacherHours($this->finished, $this->group, $this->titular, 4),
        );

        $substitution = $this->start();
        self::assertSame([$this->hoursKey($this->substitute) => 8], $this->hoursIn($this->current));
        self::assertSame([$this->hoursKey($this->titular) => 4], $this->hoursIn($this->finished));

        /** @var StayTeacherHoursRepository $repository */
        $repository = self::getContainer()->get(StayTeacherHoursRepository::class);
        $repository->findOne($this->current, $this->group, $this->substitute)?->setHours(9);
        $this->flush();

        $this->replacement->end($substitution);
        $hours = $this->hoursIn($this->current);
        self::assertSame(2, $hours[$this->hoursKey($this->substitute)] ?? null);
        self::assertSame(7, $hours[$this->hoursKey($this->titular)] ?? null);
    }

    public function testAllTheHoursComeBackIfTheSubstituteHadNone(): void
    {
        $this->persist(new StayTeacherHours($this->current, $this->group, $this->titular, 6));

        $this->replacement->end($this->start());

        self::assertSame([$this->hoursKey($this->titular) => 6], $this->hoursIn($this->current));
    }

    public function testSomethingSharedIsKeptWhileAnotherSubstitutionNeedsIt(): void
    {
        $this->group->addTeacher($this->other);
        $this->flush();
        $first  = $this->start();
        $second = $this->replacement->start($this->other, $this->substitute, $this->year);

        $this->replacement->end($first);
        self::assertTrue($this->group->getTeachers()->contains($this->substitute));
        self::assertFalse($this->group->getTutors()->contains($this->substitute));

        $this->replacement->end($second);
        self::assertFalse($this->group->getTeachers()->contains($this->substitute));
        self::assertTrue($this->group->getTeachers()->contains($this->other));
    }

    public function testHoursOfTwoReplacedTeachersGoBackToEachOne(): void
    {
        $this->persist(
            new StayTeacherHours($this->current, $this->group, $this->titular, 5),
            new StayTeacherHours($this->current, $this->group, $this->other, 4),
            new StayTeacherHours($this->current, $this->group, $this->substitute, 3),
        );
        $first  = $this->start();
        $second = $this->replacement->start($this->other, $this->substitute, $this->year);

        $breakdown = $this->replacement->breakdown($first);
        self::assertSame([5], self::hoursOf($breakdown['returned']));
        self::assertSame([7], self::hoursOf($breakdown['kept']));
        // El grupo lo tiene también por el otro docente: no lo perderá.
        self::assertNotContains('teacher', self::kinds($this->withSharedGroup($first)['returned']));

        $this->replacement->end($first);
        $this->replacement->end($second);

        $hours = $this->hoursIn($this->current);
        self::assertSame(5, $hours[$this->hoursKey($this->titular)] ?? null);
        self::assertSame(4, $hours[$this->hoursKey($this->other)] ?? null);
        self::assertSame(3, $hours[$this->hoursKey($this->substitute)] ?? null);
    }

    public function testHoursKeptForGoodAreNotGivenToTheOtherReplacedTeacher(): void
    {
        $this->persist(
            new StayTeacherHours($this->current, $this->group, $this->titular, 5),
            new StayTeacherHours($this->current, $this->group, $this->other, 4),
        );
        $this->start();
        $second = $this->replacement->start($this->other, $this->substitute, $this->year);

        $this->replacement->endForLeaver($this->titular, $this->year);
        $this->replacement->end($second);

        $hours = $this->hoursIn($this->current);
        self::assertSame(4, $hours[$this->hoursKey($this->other)] ?? null);
        self::assertSame(5, $hours[$this->hoursKey($this->substitute)] ?? null);
    }

    public function testAPositionGoesBackToTheLastTeacherItWasReceivedFrom(): void
    {
        $position = $this->position($this->current, $this->titular);
        $first    = $this->start();
        $position->setAcademicTutor($this->other);
        $this->flush();
        $second = $this->replacement->start($this->other, $this->substitute, $this->year);

        $this->replacement->end($first);
        self::assertSame($this->substitute, $position->getAcademicTutor());
        $this->replacement->end($second);
        self::assertSame($this->other, $position->getAcademicTutor());
    }

    public function testARestoredPositionIsAlsoReturned(): void
    {
        $former       = $this->position($this->current, $this->titular);
        $formerId     = $former->getId()->toRfc4122();
        $substitution = $this->start();
        $this->em->remove($former);
        $this->flush();

        $restored = $this->position($this->current, $this->substitute);
        $this->replacement->positionRestored($formerId, $restored);
        $this->flush();
        $this->replacement->end($substitution);

        self::assertSame($this->titular, $restored->getAcademicTutor());
    }

    public function testStaysAreAnnouncedOnceEverythingIsSaved(): void
    {
        $this->persist(new StayTeacherHours($this->current, $this->group, $this->titular, 6));
        $published = [];
        $hub       = new MockHub('http://localhost', new StaticTokenProvider(''), function (Update $update) use (&$published): string {
            $published[] = [$update->getTopics()[0], $this->em->getConnection()->isTransactionActive()];

            return '';
        });
        $replacement = $this->replacementWith(new StayRealtimeNotifier($hub));

        $replacement->atomically(function () use ($replacement, &$published): void {
            $replacement->start($this->titular, $this->substitute, $this->year);
            self::assertSame([], $published);
        });
        self::assertSame([['stay/' . $this->current->getId()->toRfc4122(), false]], $published);

        $published = [];
        try {
            $replacement->atomically(function () use ($replacement): void {
                $replacement->endForLeaver($this->substitute, $this->year);
                throw new \LogicException('algo falla después');
            });
            self::fail('La excepción tenía que salir.');
        } catch (\LogicException) {
        }
        self::assertSame([], $published);
    }

    public function testAFailedRolloverLeavesSubstitutionsOpen(): void
    {
        $this->start();

        /** @var AcademicYearRollover $rollover */
        $rollover = self::getContainer()->get(AcademicYearRollover::class);
        try {
            $rollover->rollOver($this->year, $this->year->getName(), false, new ImportOptions(), false, true); // nombre repetido
            self::fail('El curso repetido tenía que fallar.');
        } catch (UniqueConstraintViolationException) {
        }

        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM teacher_substitution WHERE ended_on IS NULL'));
    }

    public function testInvalidSubstitutionsAreRejected(): void
    {
        $outsider = $this->teacher('Ajena');
        $this->persist($outsider);

        self::assertSame(TeacherReplacementException::INVALID_SUBSTITUTE, $this->failure($this->titular, $this->titular));
        self::assertSame(TeacherReplacementException::INVALID_SUBSTITUTE, $this->failure($this->titular, $outsider));

        $this->start();
        self::assertSame(TeacherReplacementException::ALREADY_REPLACED, $this->failure($this->titular, $this->other));
        self::assertSame(TeacherReplacementException::REPLACED_IS_SUBSTITUTE, $this->failure($this->substitute, $this->other));
        self::assertSame(TeacherReplacementException::SUBSTITUTE_IS_REPLACED, $this->failure($this->other, $this->titular));
        self::assertSame([$this->substitute], $this->replacement->candidatesFor($this->other, $this->year));

        $next = (new AcademicYear())->setName('2027-2028')->setEducationalCentre($this->centre);
        $this->persist($next);
        $this->centre->setActiveAcademicYear($next);
        $this->flush();
        self::assertSame(TeacherReplacementException::YEAR_CHANGED, $this->failure($this->other, $this->substitute));
    }

    public function testEverythingComesBackWhenTheSubstituteLeaves(): void
    {
        $this->start();

        self::assertCount(1, $this->replacement->endForLeaver($this->substitute, $this->year));

        self::assertSame($this->titular, $this->family->getHead());
        self::assertFalse($this->group->getTeachers()->contains($this->substitute));
    }

    public function testTheSubstituteKeepsEverythingWhenTheReplacedTeacherLeaves(): void
    {
        $substitution = $this->start();

        $this->replacement->endForLeaver($this->titular, $this->year);

        self::assertFalse($substitution->isOpen());
        self::assertSame($this->substitute, $this->family->getHead());
        self::assertTrue($this->group->getTeachers()->contains($this->substitute));
    }

    public function testAnImportDoesNotRemoveATeacherWhoIsBeingReplaced(): void
    {
        $this->persist(new TeacherSubstitution($this->year, $this->other, $this->substitute, new \DateTimeImmutable()));

        /** @var TeacherRepository $teachers */
        $teachers = self::getContainer()->get(TeacherRepository::class);
        self::assertArrayHasKey($this->other->getId()->toRfc4122(), $teachers->findConnectedIdsForYear($this->year));
    }

    public function testRollingOverToAnActiveYearCopiesTheReplacedTeacher(): void
    {
        $this->start();

        /** @var AcademicYearRollover $rollover */
        $rollover = self::getContainer()->get(AcademicYearRollover::class);
        $rollover->rollOver($this->year, '2027-2028', true, new ImportOptions(importHeads: true), true, true);

        /** @var TeacherSubstitutionRepository $substitutions */
        $substitutions = self::getContainer()->get(TeacherSubstitutionRepository::class);
        self::assertSame([], $substitutions->findOpenByAcademicYear($this->year));
        self::assertSame($this->titular, $this->family->getHead());

        $heads = $this->em->createQuery('SELECT f FROM ' . ProfessionalFamily::class . ' f')->getResult();
        self::assertCount(2, $heads);
        foreach ($heads as $family) {
            self::assertInstanceOf(ProfessionalFamily::class, $family);
            self::assertSame($this->titular, $family->getHead());
        }
    }

    private function start(): TeacherSubstitution
    {
        return $this->replacement->start($this->titular, $this->substitute, $this->year);
    }

    private function failure(Teacher $replaced, Teacher $substitute): ?string
    {
        try {
            $this->replacement->start($replaced, $substitute, $this->year);
        } catch (TeacherReplacementException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** Lo que hay de verdad en la base de datos, y no en memoria. */
    private function reload(): void
    {
        foreach ([$this->group, $this->level, $this->company, $this->family] as $entity) {
            $this->em->refresh($entity);
        }
    }

    private function teacher(string $firstName): Teacher
    {
        return (new Teacher(new PersonName($firstName, 'Prueba')))->setUsername(strtolower($firstName));
    }

    private function stay(string $name, string $from, string $to): Stay
    {
        return (new Stay())->setName($name)->setAcademicYear($this->year)->addProgrammeYear($this->level)->setCalculateByTeacher(true)
            ->setStartDate(new \DateTimeImmutable($from))->setEndDate(new \DateTimeImmutable($to));
    }

    private function position(Stay $stay, Teacher $tutor): TrainingPosition
    {
        $position = (new TrainingPosition())->setStay($stay)->setAcademicTutor($tutor);
        $this->persist($position);

        return $position;
    }

    private function hoursKey(Teacher $teacher): string
    {
        return $teacher->getId()->toRfc4122();
    }

    /** @return array<string, int> */
    private function hoursIn(Stay $stay): array
    {
        /** @var StayTeacherHoursRepository $repository */
        $repository = self::getContainer()->get(StayTeacherHoursRepository::class);

        return $repository->findHoursByStay($stay)[$this->group->getId()->toRfc4122()] ?? [];
    }

    /**
     * El desglose de una sustitución cuando otro docente al que también se sustituye imparte el mismo grupo.
     *
     * @return array{returned: list<SubstitutionItem>, kept: list<SubstitutionItem>}
     */
    private function withSharedGroup(TeacherSubstitution $substitution): array
    {
        $this->group->addTeacher($this->other);
        $this->flush();

        return $this->replacement->breakdown($substitution);
    }

    /** El servicio con otro notificador y el resto de sus dependencias de verdad. */
    private function replacementWith(StayRealtimeNotifier $notifier): TeacherReplacement
    {
        $dependencies = [];
        foreach ((new \ReflectionMethod(TeacherReplacement::class, '__construct'))->getParameters() as $parameter) {
            $type = $parameter->getType();
            self::assertInstanceOf(\ReflectionNamedType::class, $type);
            $dependencies[] = $type->getName() === StayRealtimeNotifier::class ? $notifier : self::getContainer()->get($type->getName());
        }

        return (new \ReflectionClass(TeacherReplacement::class))->newInstanceArgs($dependencies);
    }

    /**
     * @param list<SubstitutionItem> $items
     *
     * @return list<int>
     */
    private static function hoursOf(array $items): array
    {
        return array_values(array_filter(array_map(static fn (SubstitutionItem $i): ?int => $i->hours, $items)));
    }

    /**
     * @param list<SubstitutionItem> $items
     *
     * @return list<string>
     */
    private static function kinds(array $items): array
    {
        $kinds = array_map(static fn (SubstitutionItem $i): string => $i->kind, $items);
        sort($kinds);

        return $kinds;
    }
}
