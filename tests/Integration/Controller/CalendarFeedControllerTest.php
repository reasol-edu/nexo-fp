<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\CalendarFeed;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\ProfessionalFamily;
use App\Entity\Programme;
use App\Entity\ProgrammeYear;
use App\Entity\Stay;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;

final class CalendarFeedControllerTest extends ControllerTestCase
{
    private const string PAGE = '/calendario/suscripcion';

    private EducationalCentre $centre;
    private AcademicYear $year;
    private Teacher $coordinator;
    private Stay $own;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centre      = (new EducationalCentre())->setCode('46000001')->setName('IES Uno')->setCity('Sevilla');
        $this->year        = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($this->centre);
        $this->coordinator = (new Teacher(new PersonName('Cora', 'Dual')))->setUsername('cora.dual');
        $this->persist($this->centre, $this->year, $this->coordinator);
        $this->centre->setActiveAcademicYear($this->year);

        $this->own = $this->makeStay('Prácticas; primavera, 2.º', 'Desarrollo de Aplicaciones Web con un nombre larguísimo que obliga a partir la línea en dos', $this->coordinator);
        $this->makeStay('Estancia ajena', 'Cocina', null);
    }

    public function testTheFeedHasOnlyTheStaysTheTeacherCanSee(): void
    {
        $url = $this->subscribe();
        $this->client->restart();
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/calendar; charset=utf-8');
        $ics = (string) $this->client->getResponse()->getContent();
        foreach (explode("\r\n", $ics) as $line) {
            self::assertLessThanOrEqual(75, \strlen($line));
        }
        $unfolded = str_replace("\r\n ", '', $ics);
        self::assertSame(1, substr_count($unfolded, 'BEGIN:VEVENT'));
        self::assertStringContainsString('SUMMARY:Prácticas\; primavera\, 2.º' . "\r\n", $unfolded);
        self::assertStringContainsString("DTSTART;VALUE=DATE:20260301\r\nDTEND;VALUE=DATE:20260701\r\n", $unfolded, 'el final no se incluye en los eventos de día completo');
        self::assertStringContainsString('obliga a partir la línea en dos', $unfolded);
        self::assertStringContainsString('/estancias/' . $this->own->getId()->toRfc4122(), $unfolded);
    }

    public function testTheAddressIsShownOnceAndOnlyItsHashIsStored(): void
    {
        $url   = $this->subscribe();
        $token = basename($url, '.ics');

        $this->client->request('GET', self::PAGE);
        self::assertStringNotContainsString($token, (string) $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('main', 'Tienes una dirección activa');
        self::assertNotContains($token, $this->em->getConnection()->fetchFirstColumn('SELECT token_hash FROM calendar_feed'));
    }

    public function testRenewingAndDisablingRevokeTheAddress(): void
    {
        $first  = $this->subscribe();
        $second = $this->subscribe();
        $this->client->request('GET', $first);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $second);
        self::assertResponseIsSuccessful();

        $this->submit('/desactivar');
        self::assertResponseRedirects(self::PAGE);
        $this->client->request('GET', $second);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->em->getRepository(CalendarFeed::class)->count([]));
    }

    public function testItStopsWorkingWhenTheTeacherLosesAccess(): void
    {
        $url = $this->subscribe();
        $this->client->restart();

        $teacher = $this->em->getRepository(Teacher::class)->findOneBy(['username' => 'cora.dual']);
        self::assertNotNull($teacher);
        $teacher->setActive(false);
        $this->em->flush();
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnImpersonatorCannotTakeAnAddress(): void
    {
        $admin = (new Teacher(new PersonName('Ada', 'Admin')))->setUsername('admin.1')->setAdmin(true);
        $this->persist($admin);
        $this->loginAs($admin, $this->centre);
        $this->client->request('GET', self::PAGE);
        $token = $this->client->getCrawler()->filter('main [name="_token"]')->attr('value');
        $this->postToFirewall('/acceder-como', 'switch_user', ['_switch_user' => 'cora.dual']);

        $this->client->request('POST', self::PAGE . '/generar', ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em->getRepository(CalendarFeed::class)->count([]));
    }

    private function subscribe(): string
    {
        $this->loginAs($this->coordinator, $this->centre, false);
        $this->submit('/generar');

        return (string) $this->client->followRedirect()->filter('#feed-url')->attr('value');
    }

    private function submit(string $action): void
    {
        $token = $this->client->request('GET', self::PAGE)->filter('main [name="_token"]')->attr('value');
        $this->client->request('POST', self::PAGE . $action, ['_token' => $token]);
    }

    private function makeStay(string $name, string $programmeName, ?Teacher $coordinator): Stay
    {
        $family    = (new ProfessionalFamily())->setName('Familia ' . $programmeName)->setAcademicYear($this->year);
        $programme = (new Programme())->setName($programmeName)->setAcademicYear($this->year)->setProfessionalFamily($family);
        $level     = (new ProgrammeYear())->setName('2.º')->setProgramme($programme);
        if ($coordinator !== null) {
            $level->addCoordinator($coordinator);
        }
        $stay = (new Stay())->setName($name)->setAcademicYear($this->year)
            ->setStartDate(new \DateTimeImmutable('2026-03-01'))->setEndDate(new \DateTimeImmutable('2026-06-30'))
            ->addProgrammeYear($level);
        $this->persist($family, $programme, $level, $stay);

        return $stay;
    }
}
