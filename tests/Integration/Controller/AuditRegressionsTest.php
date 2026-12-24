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
use App\Entity\Worker;
use App\Http\DateInput;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Fallos funcionales encontrados en la auditoría de diciembre de 2026. */
class AuditRegressionsTest extends ControllerTestCase
{
    private EducationalCentre $centre;
    private AcademicYear $year;
    private ProgrammeYear $level;
    private Group $morning;
    private Group $evening;

    protected function setUp(): void
    {
        parent::setUp();

        $admin         = (new Teacher(new PersonName('Admin', 'Global')))->setUsername('admin.1')->setAdmin(true);
        $this->centre  = (new EducationalCentre())->setCode('41000001')->setName('IES Test')->setCity('Sevilla');
        $this->year    = (new AcademicYear())->setName('2026/2027')->setEducationalCentre($this->centre);
        $family        = (new ProfessionalFamily())->setName('Informática')->setAcademicYear($this->year);
        $daw           = (new Programme())->setName('DAW')->setProfessionalFamily($family)->setAcademicYear($this->year);
        $this->level   = (new ProgrammeYear())->setName('2.º')->setProgramme($daw);
        $this->morning = (new Group())->setName('2DAW-M')->setProgrammeYear($this->level);
        $this->evening = (new Group())->setName('2DAW-T')->setProgrammeYear($this->level);
        $this->persist($admin, $this->centre, $this->year, $family, $daw, $this->level, $this->morning, $this->evening);
        $this->centre->setActiveAcademicYear($this->year);
        $this->flush();
        $this->loginAs($admin, $this->centre);
    }

    /** «/estancias/{id}» se quedaba con esta dirección y el botón «Exportar» daba error. */
    public function testPendingSignaturesCanBeExported(): void
    {
        $this->client->request('GET', '/estancias/exportar-pendientes');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('puestos-pendientes-firma', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    /** Un estudiante matriculado en dos unidades aparece en dos filas del fichero de Séneca. */
    public function testAStudentInTwoRowsIsImportedOnceIntoBothGroups(): void
    {
        $url   = '/admin/centros/' . $this->centre->getId()->toRfc4122() . '/estudiantes/importar';
        $token = $this->client->request('GET', $url)->filter('[name="_token"]')->first()->attr('value');
        $path  = (string) tempnam(sys_get_temp_dir(), 'nexo_test_');
        file_put_contents($path, implode("\n", [
            '"Estado Matrícula","Nº Id. Escolar","Primer apellido","Segundo apellido","Nombre","Unidad","NºSeg.Social"',
            '"","1000001","García","López","Ana","2DAW-M","41000"',
            '"","1000001","García","López","Ana","2DAW-T","41000"',
        ]));
        $preview = $this->client->request('POST', $url, ['_token' => $token], ['csv' => new UploadedFile($path, 'a.csv', 'text/csv', null, true)]);
        @unlink($path);

        $this->client->request('POST', $url, [
            'import_confirmed' => '1',
            'import_id'        => $preview->filter('[name="import_id"]')->attr('value'),
            '_token'           => $preview->filter('[name="_token"]')->first()->attr('value'),
            'groups'           => [$this->morning->getId()->toRfc4122(), $this->evening->getId()->toRfc4122()],
        ]);

        self::assertResponseRedirects();
        $this->em->clear();
        $students = $this->em->getRepository(Student::class)->findBy(['studentId' => '1000001']);
        self::assertCount(1, $students);
        self::assertCount(2, $students[0]->getGroups());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', '1');
    }

    /** Si el centro no se puede eliminar, tampoco debe perder su curso activo. */
    public function testAFailedCentreDeletionLeavesItsActiveYear(): void
    {
        $company = (new Company())->setName('Empresa')->setVatNumber('B11111111')->setCity('Sevilla')->setEducationalCentre($this->centre);
        $this->persist($company);
        $url   = '/admin/centros/' . $this->centre->getId()->toRfc4122();
        $token = $this->client->request('GET', $url)->filter('form[action$="/eliminar"] [name="_token"]')->first()->attr('value');

        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $this->client->request('POST', $url . '/eliminar', ['_token' => $token]);
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = OFF');

        self::assertResponseRedirects();
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM educational_centre WHERE active_academic_year_id IS NOT NULL'));
    }

    public function testAStayCannotHaveADateThatDoesNotExist(): void
    {
        $token = $this->client->request('GET', '/estancias/nueva')->filter('[name="_token"]')->last()->attr('value');

        $this->client->request('POST', '/estancias/nueva', [
            '_token' => $token, 'name' => 'Estancia', 'programme_year_ids' => [$this->level->getId()->toRfc4122()],
            'start_date' => '2027-02-31', 'end_date' => '2027-05-31',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->em->getRepository(Stay::class)->count());
    }

    #[DataProvider('dates')]
    public function testDateInput(string $value, ?string $expected): void
    {
        self::assertSame($expected, DateInput::parse($value)?->format('Y-m-d H:i:s'));
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function dates(): iterable
    {
        yield 'válida' => ['2027-02-28', '2027-02-28 00:00:00'];
        yield 'día inexistente' => ['2027-02-31', null];
        yield 'vacía' => ['', null];
        yield 'otro formato' => ['28/02/2027', null];
    }

    public function testAWorkerWithAnInvalidEmailIsRejected(): void
    {
        $company = (new Company())->setName('Empresa')->setVatNumber('B11111111')->setCity('Sevilla')->setEducationalCentre($this->centre);
        $this->persist($company);
        $url   = '/empresas/' . $company->getId()->toRfc4122();
        $token = $this->client->request('GET', $url)->filter('form[action$="/empleados"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url . '/empleados', [
            '_token' => $token, 'first_name' => 'Ana', 'last_name' => 'García', 'national_id' => '12345678Z', 'work_email' => 'no-es-un-correo',
        ]);

        self::assertResponseRedirects();
        self::assertSame(0, $this->em->getRepository(Worker::class)->count());
    }

    /** El nombre del curso es texto libre: no puede romper la cabecera de la descarga. */
    public function testTheOfferExportHasASafeFilename(): void
    {
        $this->client->request('GET', '/admin/centros/' . $this->centre->getId()->toRfc4122() . '/familias/exportar');

        self::assertResponseIsSuccessful();
        self::assertSame('attachment; filename="oferta-41000001-2026-2027.json"', $this->client->getResponse()->headers->get('Content-Disposition'));
    }
}
