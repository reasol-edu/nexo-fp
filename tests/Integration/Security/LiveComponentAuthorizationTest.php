<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\AcademicYear;
use App\Entity\CentreSettingValue;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\ProfessionalFamily;
use App\Entity\Programme;
use App\Entity\ProgrammeYear;
use App\Entity\Stay;
use App\Entity\Teacher;
use App\Entity\TeacherSettingValue;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * El estado de un componente Live viaja firmado en la página y se puede volver a enviar más tarde, cuando
 * quien lo tiene ya no conserva los permisos con los que se generó. `mount()` no se ejecuta en esas
 * peticiones, así que cada componente debe volver a comprobar el acceso.
 */
class LiveComponentAuthorizationTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    #[DataProvider('adminComponents')]
    public function testAnOldGlobalAdminPageCannotBeReplayedWithoutTheRole(string $component): void
    {
        $admin   = $this->teacher('admin.1')->setAdmin(true);
        $teacher = $this->teacher('docente.1');
        $centre  = $this->centre('41000001');
        $this->persist($admin, $teacher, $centre);

        $this->loginAs($teacher, $centre); // le da el acceso mínimo al centro
        $this->loginAs($admin, $centre);
        $state = $this->signedState($component);

        $this->loginAs($teacher, $centre);

        self::assertSame(403, $this->replay($component, $state));
    }

    /** @return iterable<string, array{string}> */
    public static function adminComponents(): iterable
    {
        yield 'docentes' => ['Admin:TeacherListComponent'];
        yield 'centros' => ['Admin:EducationalCentreListComponent'];
        yield 'registro de actividad' => ['Admin:ActivityLogListComponent'];
        yield 'registro de correos' => ['Admin:EmailNotificationLogListComponent'];
    }

    #[DataProvider('centreComponents')]
    public function testAnOldCentreAdminPageCannotBeReplayedWithoutTheRole(string $component): void
    {
        $directivo = $this->teacher('directivo.1');
        $centre    = $this->centre('41000001');
        $year      = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $this->persist($directivo, $centre, $year);
        $this->loginAs($directivo, $centre); // le da el acceso mínimo al centro, que conserva al final
        $centre->setActiveAcademicYear($year)->addAdmin($directivo);
        $this->flush();
        $state = $this->signedState($component, ['centre' => $centre]);
        self::assertSame(200, $this->replay($component, $state));

        $centre = $this->em->find(EducationalCentre::class, $centre->getId());
        self::assertNotNull($centre);
        foreach ($centre->getAdmins()->toArray() as $admin) {
            $centre->removeAdmin($admin);
        }
        $this->flush();

        self::assertSame(403, $this->replay($component, $state));
    }

    /** @return iterable<string, array{string}> */
    public static function centreComponents(): iterable
    {
        yield 'estudiantes' => ['Admin:StudentListComponent'];
        yield 'docentes del curso' => ['Admin:TeacherCentreListComponent'];
        yield 'oferta formativa' => ['Admin:ProfessionalFamilyListComponent'];
        yield 'registro de correos' => ['Admin:EmailNotificationLogListComponent'];
    }

    public function testAStayCannotBeReadWithoutPermissionToViewIt(): void
    {
        $admin   = $this->teacher('admin.1')->setAdmin(true);
        $teacher = $this->teacher('docente.1');
        $centre  = $this->centre('41000001');
        $year    = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $family  = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($year);
        $daw     = (new Programme())->setName('DAW')->setProfessionalFamily($family)->setAcademicYear($year);
        $level   = (new ProgrammeYear())->setName('2.º')->setProgramme($daw);
        $stay    = (new Stay())->setName('Estancia')->setAcademicYear($year)->addProgrammeYear($level)
            ->setStartDate(new \DateTimeImmutable('-1 day'))->setEndDate(new \DateTimeImmutable('+1 day'));
        $this->persist($admin, $teacher, $centre, $year, $family, $daw, $level, $stay);

        $this->loginAs($teacher, $centre);
        $this->loginAs($admin, $centre);
        $state = $this->signedState('StayDetailComponent', ['stayId' => $stay->getId()->toRfc4122()]);

        $this->loginAs($teacher, $centre);

        self::assertSame(403, $this->replay('StayDetailComponent', $state));
    }

    /** La dirección de un centro que además da clase en otro no puede cambiar los ajustes de ese otro. */
    public function testCentreSettingsCannotBeSavedInAnotherCentre(): void
    {
        $directivo = $this->teacher('directivo.1');
        $own       = $this->centre('41000001')->addAdmin($directivo);
        $other     = $this->centre('41000002');
        $this->persist($directivo, $own, $other);

        $this->loginAs($directivo, $other);
        $this->loginAs($directivo, $own);
        $state = $this->signedState('SettingsComponent', ['scope' => 'centre']);

        // Con la página de ajustes de su centro aún abierta, cambia al otro centro en otra pestaña.
        $this->loginAs($directivo, $other);
        $status = $this->replay('SettingsComponent', $state, 'save', ['key' => 'email.notifications', 'value' => 'false']);

        self::assertSame(0, $this->em->getRepository(CentreSettingValue::class)->count());
        self::assertSame(403, $status);
    }

    /** Un ajuste solo global no se puede guardar en el ámbito personal. */
    public function testASettingCannotBeSavedOutsideItsScopes(): void
    {
        $teacher = $this->teacher('docente.1');
        $centre  = $this->centre('41000001');
        $this->persist($teacher, $centre);
        $this->loginAs($teacher, $centre);

        $state = $this->signedState('SettingsComponent', ['scope' => 'teacher']);
        $this->replay('SettingsComponent', $state, 'save', ['key' => 'maintenance.enabled', 'value' => 'true']);

        self::assertSame(0, $this->em->getRepository(TeacherSettingValue::class)->count());
    }

    /**
     * El estado firmado que recibe el navegador al abrir la página.
     *
     * @param array<string, mixed> $data
     */
    private function signedState(string $component, array $data = []): string
    {
        $html = $this->createLiveComponent($component, $data, $this->client)->render();

        return (string) $html->crawler()->filter('[data-live-props-value]')->attr('data-live-props-value');
    }

    /**
     * Envía ese estado como quien tiene ahora la sesión abierta y devuelve el código de respuesta.
     *
     * @param array<string, string> $args
     */
    private function replay(string $component, string $state, ?string $action = null, array $args = []): int
    {
        $this->client->catchExceptions(true); // createLiveComponent() lo desactiva
        $this->client->request('POST', '/_components/' . $component . ($action !== null ? '/' . $action : ''), [
            'data' => json_encode(['props' => json_decode($state, true), 'args' => $args], \JSON_THROW_ON_ERROR),
        ]);

        return $this->client->getResponse()->getStatusCode();
    }

    private function teacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Nombre', $username)))->setUsername($username);
    }

    private function centre(string $code): EducationalCentre
    {
        return (new EducationalCentre())->setCode($code)->setName('IES ' . $code)->setCity('Sevilla');
    }
}
