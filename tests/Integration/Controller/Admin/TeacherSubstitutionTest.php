<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\ProfessionalFamily;
use App\Entity\Stay;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Entity\TrainingPosition;
use App\Repository\ProfessionalFamilyRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Tests\Integration\ControllerTestCase;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/** Las pantallas de sustitución y las que terminan una: quitar del curso, cambiar de curso y eliminar la cuenta. */
class TeacherSubstitutionTest extends ControllerTestCase
{
    private Teacher $admin;
    private Teacher $titular;
    private Teacher $substitute;
    private EducationalCentre $centre;
    private AcademicYear $year;
    private ProfessionalFamily $family;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin      = $this->teacher('Admin')->setAdmin(true);
        $this->titular    = $this->teacher('Titular');
        $this->substitute = $this->teacher('Sustituta');
        $this->centre     = (new EducationalCentre())->setCode('41000001')->setName('IES Inventado')->setCity('Sevilla');
        $this->year       = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $this->family     = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($this->year)->setHead($this->titular);
        $this->persist($this->admin, $this->titular, $this->substitute, $this->centre, $this->year, $this->family);
        $this->year->addTeacher($this->titular)->addTeacher($this->substitute);
        $this->centre->setActiveAcademicYear($this->year);
        $this->flush();
    }

    public function testACentreAdminStartsAndEndsASubstitution(): void
    {
        $manager = $this->teacher('Dirección');
        $this->persist($manager);
        $this->centre->addAdmin($manager);
        $this->flush();
        $this->loginAs($manager);

        $crawler = $this->client->request('GET', $this->url());
        $crawler = $this->client->click($crawler->filter('a[href$="/' . $this->titular->getId()->toRfc4122() . '/sustituir"]')->link());
        self::assertStringContainsString('Sustituta', $crawler->filter('#substitute')->text());
        self::assertStringNotContainsString('Titular', $crawler->filter('#substitute')->text());
        self::assertSelectorTextContains('form section', 'Informática');
        $this->client->submitForm('Empezar la sustitución', ['substitute' => $this->substitute->getId()->toRfc4122()]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-testid="substitution-returned"]', 'Informática');
        $this->assertHead($this->substitute);

        $this->client->request('GET', $this->url());
        self::assertSelectorTextContains('tbody', 'Le sustituye Sustituta Prueba');
        self::assertSelectorTextContains('tbody', 'Sustituye a Titular Prueba');
        $this->client->clickLink('Gestionar sustitución');
        $this->client->submitForm('Terminar sustitución');
        self::assertResponseRedirects($this->url());
        $this->assertHead($this->titular);
        self::assertCount(0, $this->open());
    }

    public function testAnInvalidSubstituteIsExplained(): void
    {
        $this->loginAs($this->admin);
        $url     = $this->url('/' . $this->titular->getId()->toRfc4122() . '/sustituir');
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->attr('value');

        foreach (['', 'no-es-un-id', $this->titular->getId()->toRfc4122(), $this->admin->getId()->toRfc4122()] as $id) {
            $this->client->request('POST', $url, ['_token' => $token, 'substitute' => $id]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('#substitute-error', 'Elige un docente del curso.');
        }
        self::assertCount(0, $this->open());
    }

    public function testTeachersAndForgedRequestsAreRejected(): void
    {
        $substitution = $this->substitution();
        $id           = $substitution->getId()->toRfc4122();

        $this->loginAs($this->admin);
        $this->client->request('POST', $this->url('/sustituciones/' . $id . '/terminar'), ['_token' => 'falso']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->url('/' . $this->titular->getId()->toRfc4122() . '/sustituir'), ['_token' => 'falso']);
        self::assertResponseStatusCodeSame(403);

        $this->loginAs($this->titular);
        $this->client->request('GET', $this->url('/sustituciones/' . $id));
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($substitution->isOpen());
    }

    public function testASubstitutionOfAnotherCentreIsNotFound(): void
    {
        $id     = $this->substitution()->getId()->toRfc4122();
        $centre = (new EducationalCentre())->setCode('41000002')->setName('IES Ajeno')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $this->persist($centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($this->admin);

        $this->client->request('GET', '/admin/centros/' . $centre->getId()->toRfc4122() . '/docentes-curso/sustituciones/' . $id);

        self::assertResponseStatusCodeSame(404);
    }

    public function testRemovingTheReplacedTeacherMakesItPermanent(): void
    {
        $this->substitution();
        $this->loginAs($this->admin);

        $crawler = $this->client->request('GET', $this->url());
        $form    = $crawler->filter('form[action$="/' . $this->titular->getId()->toRfc4122() . '/quitar"]');
        self::assertStringContainsString('definitiva', (string) $form->attr('data-confirm'));
        $this->client->submit($form->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Sustituta Prueba se queda con lo que tenía Titular Prueba.');
        self::assertCount(0, $this->open());
        $this->assertHead($this->substitute);
    }

    public function testActivatingAnotherYearEndsSubstitutions(): void
    {
        $this->substitution();
        $next = (new AcademicYear())->setName('2027-2028')->setEducationalCentre($this->centre);
        $this->persist($next);
        $this->loginAs($this->admin);

        $crawler = $this->client->request('GET', '/admin/centros/' . $this->centre->getId()->toRfc4122());
        $form    = $crawler->filter('form[action$="/activar"]');
        self::assertStringContainsString('1 sustitución', (string) $form->attr('data-confirm'));
        $this->client->submit($form->form());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Han terminado 1 sustitución(es) de docentes del curso anterior.');
        self::assertCount(0, $this->open());
        $this->assertHead($this->titular);
    }

    public function testAConflictWithAnotherEditionIsExplained(): void
    {
        $stay = (new Stay())->setName('En curso')->setAcademicYear($this->year)
            ->setStartDate(new \DateTimeImmutable('-1 day'))->setEndDate(new \DateTimeImmutable('+1 day'));
        $position = (new TrainingPosition())->setStay($stay)->setAcademicTutor($this->titular);
        $this->persist($stay, $position);
        $this->loginAs($this->admin);
        $this->client->request('GET', $this->url('/' . $this->titular->getId()->toRfc4122() . '/sustituir'));

        // Alguien guarda el puesto justo después de que se lea: en la base de datos ya hay otra versión.
        $this->em->getEventManager()->addEventListener(Events::onFlush, new class {
            public function onFlush(OnFlushEventArgs $args): void
            {
                $args->getObjectManager()->getConnection()->executeStatement('UPDATE training_position SET version = version + 1');
            }
        });
        $this->client->submitForm('Empezar la sustitución', ['substitute' => $this->substitute->getId()->toRfc4122()]);

        self::assertResponseRedirects($this->url());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM teacher_substitution'));
    }

    public function testATooLongYearNameIsExplained(): void
    {
        $this->substitution();
        $this->loginAs($this->admin);
        $this->client->request('GET', '/admin/centros/' . $this->centre->getId()->toRfc4122() . '/siguiente-curso');

        $this->client->submitForm('Preparar curso', ['name' => str_repeat('a', 51), 'activate' => true]);

        self::assertSelectorTextContains('body', 'El nombre no puede tener más de 50 caracteres.');
        self::assertCount(1, $this->open());
    }

    public function testDeletingTheSubstituteAccountGivesEverythingBack(): void
    {
        $this->substitution();
        $id = $this->substitute->getId()->toRfc4122();
        $this->loginAs($this->admin);

        $crawler = $this->client->request('GET', '/admin/docentes');
        $token   = $crawler->filter('form[action$="/' . $id . '/eliminar"] [name="_token"]')->attr('value');
        $this->client->request('POST', '/admin/docentes/' . $id . '/eliminar', ['_token' => $token]);
        $this->client->followRedirect();

        self::assertSelectorTextNotContains('body', 'Sustituta');
        $this->assertHead($this->titular);
        self::assertCount(0, $this->open());
    }

    /** Quién dirige la familia, leído de la base de datos. */
    private function assertHead(Teacher $expected): void
    {
        $this->em->clear();
        /** @var ProfessionalFamilyRepository $families */
        $families = self::getContainer()->get(ProfessionalFamilyRepository::class);

        self::assertCount(1, $families->findByYearAndHead($this->year, $expected));
    }

    private function substitution(): TeacherSubstitution
    {
        /** @var \App\Service\TeacherReplacement $replacement */
        $replacement = self::getContainer()->get(\App\Service\TeacherReplacement::class);

        return $replacement->start($this->titular, $this->substitute, $this->year);
    }

    /** @return list<TeacherSubstitution> */
    private function open(): array
    {
        /** @var TeacherSubstitutionRepository $repository */
        $repository = self::getContainer()->get(TeacherSubstitutionRepository::class);

        return $repository->findOpenByAcademicYear($this->year);
    }

    private function url(string $path = ''): string
    {
        return '/admin/centros/' . $this->centre->getId()->toRfc4122() . '/docentes-curso' . $path;
    }

    private function teacher(string $firstName): Teacher
    {
        return (new Teacher(new PersonName($firstName, 'Prueba')))->setUsername('prueba.' . md5($firstName));
    }
}
