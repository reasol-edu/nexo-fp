<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Service\XlsxExporter;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AccountSecurityTest extends ControllerTestCase
{
    // ── sesiones ──────────────────────────────────────────────────────────────

    public function testDeactivatingAnAccountClosesItsOpenSession(): void
    {
        $teacher = $this->teacher('docente.1');
        $this->persist($teacher);
        $this->loginAs($teacher);
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();

        $this->em->find(Teacher::class, $teacher->getId())?->setActive(false);
        $this->flush();

        $this->client->request('GET', '/perfil');
        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->request('GET', '/perfil');
        self::assertResponseRedirects('/login');
    }

    public function testAnAdminCanStillImpersonateADeactivatedAccount(): void
    {
        $admin   = $this->teacher('admin.1')->setAdmin(true);
        $teacher = $this->teacher('docente.1')->setActive(false);
        $this->persist($admin, $teacher);
        $this->loginAs($admin);

        $this->postToFirewall('/acceder-como', 'switch_user', ['_switch_user' => 'docente.1']);
        $this->client->request('GET', '/perfil');

        self::assertResponseIsSuccessful();
    }

    // ── enlaces de un solo uso ────────────────────────────────────────────────

    /** Con una copia de la base de datos no se debe poder restablecer la contraseña de nadie. */
    public function testTokensAreNotStoredInPlainText(): void
    {
        $teacher = $this->teacher('docente.1')
            ->setPasswordResetToken('secreto-contrasena')
            ->setPasswordResetTokenExpiresAt(new \DateTimeImmutable('+1 hour'))
            ->setEmailVerificationToken('secreto-correo');
        $this->persist($teacher);

        $row = $this->em->getConnection()->fetchAssociative('SELECT password_reset_token, email_verification_token FROM teacher');
        self::assertIsArray($row);
        self::assertNotContains('secreto-contrasena', $row);
        self::assertNotContains('secreto-correo', $row);

        $this->client->request('GET', '/contrasena/restablecer/secreto-contrasena');
        self::assertSelectorExists('input[name="password_confirm"]');
        // El valor guardado no sirve como enlace.
        $this->client->request('GET', '/contrasena/restablecer/' . $row['password_reset_token']);
        self::assertSelectorNotExists('input[name="password_confirm"]');
    }

    // ── cambio de correo ──────────────────────────────────────────────────────

    /** El correo sirve para restablecer la contraseña: cambiarlo equivale a tomar la cuenta. */
    public function testChangingTheEmailRequiresTheCurrentPassword(): void
    {
        $teacher = $this->teacher('docente.1')->setEmail('antes@ejemplo.org');
        $teacher->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($teacher, 'contraseña-actual'));
        $this->persist($teacher);
        $this->loginAs($teacher);

        $this->submitProfile(['email' => 'nuevo@ejemplo.org']);
        self::assertSelectorTextContains('body', 'Introduce tu contraseña actual');
        $this->submitProfile(['email' => 'nuevo@ejemplo.org', 'current_password' => 'otra-cosa']);
        self::assertSelectorTextContains('body', 'La contraseña actual no es correcta');
        $this->em->clear();
        self::assertNull($this->em->find(Teacher::class, $teacher->getId())?->getPendingEmail());

        $this->submitProfile(['email' => 'nuevo@ejemplo.org', 'current_password' => 'contraseña-actual']);
        self::assertResponseRedirects('/perfil');
        $this->em->clear();
        self::assertSame('nuevo@ejemplo.org', $this->em->find(Teacher::class, $teacher->getId())?->getPendingEmail());
    }

    // ── contraseñas puestas desde Administración ──────────────────────────────

    public function testAdministrationAppliesThePasswordPolicy(): void
    {
        $admin = $this->teacher('admin.1')->setAdmin(true);
        $this->persist($admin);
        $this->loginAs($admin);
        $token = $this->client->request('GET', '/admin/docentes/nuevo')->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/admin/docentes/nuevo', [
            '_token' => $token, 'first_name' => 'Ana', 'last_name' => 'García', 'username' => 'ana.garcia',
            'password' => 'corta', 'active' => '1', 'auth_method' => 'local',
        ]);

        self::assertSelectorTextContains('body', 'al menos 12 caracteres');
        self::assertNull($this->em->getRepository(Teacher::class)->findOneBy(['username' => 'ana.garcia']));
    }

    // ── rutas ─────────────────────────────────────────────────────────────────

    /** Un identificador mal formado es una página que no existe, no un error del servidor. */
    #[DataProvider('malformedPaths')]
    public function testMalformedIdentifiersAreNotFound(string $path): void
    {
        $centre = $this->centreWithYear();
        $admin  = $this->teacher('admin.1')->setAdmin(true);
        $this->persist($admin);
        $this->loginAs($admin, $centre);

        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(404);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedPaths(): iterable
    {
        yield 'estancia' => ['/estancias/no-es-un-id'];
        yield 'empresa' => ['/empresas/no-es-un-id'];
        yield 'centro' => ['/admin/centros/no-es-un-id'];
        yield 'docente' => ['/admin/docentes/no-es-un-id'];
    }

    public function testTheReturnAddressOfAStudentProfileStaysInTheApplication(): void
    {
        $centre  = $this->centreWithYear();
        $year    = $centre->getActiveAcademicYear();
        self::assertNotNull($year);
        $family  = (new \App\Entity\ProfessionalFamily())->setName('Informática')->setAcademicYear($year);
        $daw     = (new \App\Entity\Programme())->setName('DAW')->setProfessionalFamily($family)->setAcademicYear($year);
        $level   = (new \App\Entity\ProgrammeYear())->setName('2.º')->setProgramme($daw);
        $group   = (new \App\Entity\Group())->setName('2DAW')->setProgrammeYear($level);
        $student = (new Student(new PersonName('Ana', 'García')))->setStudentId('1000001');
        $student->addGroup($group);
        $admin   = $this->teacher('admin.1')->setAdmin(true);
        $this->persist($family, $daw, $level, $group, $student, $admin);
        $this->loginAs($admin, $centre);

        // El navegador descarta el tabulador y lo que queda, «//otro.sitio», es otro dominio.
        $crawler = $this->client->request('GET', '/estudiantes/' . $student->getId()->toRfc4122() . '/ficha?return=' . rawurlencode("/\t/otro.sitio"));

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('otro.sitio', $crawler->html());
    }

    public function testPagesCannotBeFramedByOtherSites(): void
    {
        $this->client->request('GET', '/login');

        $headers = $this->client->getResponse()->headers;
        self::assertSame('SAMEORIGIN', $headers->get('X-Frame-Options'));
        self::assertStringContainsString("frame-ancestors 'self'", (string) $headers->get('Content-Security-Policy'));
    }

    // ── exportaciones ─────────────────────────────────────────────────────────

    /** Un texto que empieza por «=» no debe convertirse en una fórmula al abrir el libro. */
    public function testExportsNeverContainFormulas(): void
    {
        $response = self::getContainer()->get(XlsxExporter::class)->createResponse('x.xlsx', ['Nombre'], [['=HYPERLINK("https://otro.sitio";"Pulsa")']]);
        $path     = $response->getFile()->getPathname();
        self::assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        self::assertStringContainsString('HYPERLINK', $sheet);
        self::assertStringNotContainsString('<f>', $sheet, 'la celda es texto, no una fórmula');
    }

    // ── ayudas ────────────────────────────────────────────────────────────────

    /** @param array<string, string> $values */
    private function submitProfile(array $values): void
    {
        $token = $this->client->request('GET', '/perfil')->filter('[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/perfil', $values + ['_token' => $token, 'first_name' => 'Nombre', 'last_name' => 'Apellido']);
    }

    private function teacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Nombre', 'Apellido')))->setUsername($username);
    }

    private function centreWithYear(): EducationalCentre
    {
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES Test')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $this->persist($centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();

        return $centre;
    }
}
