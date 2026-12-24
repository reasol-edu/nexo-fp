<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\CentreSettingValue;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\SettingImage;
use App\Entity\Teacher;
use App\Service\AppSettings;
use App\Service\Pdf\PdfLayout;
use App\Service\Pdf\PdfLayoutBuilder;
use App\Service\PdfService;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/** El encabezado, el pie y los logotipos de los informes: ajustes, subida de imágenes y PDF. */
final class ReportLayoutTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    private Teacher $head;
    private EducationalCentre $centre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->head   = (new Teacher(new PersonName('Ana', 'Ruiz')))->setUsername('a.ruiz');
        $this->centre = (new EducationalCentre())->setCode('41000001')->setName('IES «Uno» & Dos')->setCity('Sevilla')->addAdmin($this->head);
        $this->persist($this->head, $this->centre);
    }

    private function definition(string $key): SettingDefinition
    {
        return $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => $key]) ?? throw new \LogicException($key);
    }

    private function setGlobal(string $key, string $value, bool $locked = false): void
    {
        $this->persist((new GlobalSettingValue())->setDefinition($this->definition($key))->setValue($value)->setLocked($locked));
    }

    private function layout(): PdfLayout
    {
        $settings = self::getContainer()->get(AppSettings::class);
        $builder  = self::getContainer()->get(PdfLayoutBuilder::class);
        \assert($settings instanceof AppSettings && $builder instanceof PdfLayoutBuilder);
        $settings->invalidate();

        return $builder->build($this->centre, 'Estancia de prueba', '2026-2027');
    }

    private function png(int $width = 40, int $height = 20): string
    {
        $path = tempnam(sys_get_temp_dir(), 'logo');
        \assert($path !== false);
        imagepng(imagecreatetruecolor($width, $height), $path);

        return $path;
    }

    private function upload(string $path, string $name = 'logo.png', string $url = '/mi-centro/ajustes'): void
    {
        $crawler = $this->client->request('GET', $url);
        $form    = $crawler->filter('form[action$="/imagenes/reports.logo"]');
        $this->client->request('POST', (string) $form->attr('action'), ['_token' => $form->filter('[name="_token"]')->attr('value')], ['image' => new UploadedFile($path, $name, null, null, true)]);
    }

    /** @return list<string> */
    private function images(): array
    {
        $this->em->clear();

        return array_map(static fn (SettingImage $image): string => $image->getHash(), $this->em->getRepository(SettingImage::class)->findAll());
    }

    public function testWithoutSettingsTheFactoryOnesAreUsed(): void
    {
        $layout = $this->layout();

        self::assertStringContainsString('Curso {academic_year}', $layout->header);
        self::assertStringNotContainsString('{logo}', $layout->header);
        self::assertStringContainsString('Generado con', $layout->footer);
        self::assertSame('IES «Uno» & Dos', $layout->values['centre_name']);
        self::assertSame('2026-2027', $layout->values['academic_year']);
    }

    public function testACentreSavesItsOwnAndGoesBackToThePlatformOne(): void
    {
        $this->setGlobal(PdfLayoutBuilder::FOOTER, '<p>De la plataforma</p>');
        $this->loginAs($this->head, $this->centre);
        $component = $this->createLiveComponent('SettingsComponent', ['scope' => 'centre'], $this->client);
        self::assertStringContainsString('De la plataforma', (string) $component->render());

        $component->call('save', ['key' => PdfLayoutBuilder::FOOTER, 'value' => '<p onclick="x()" style="position: fixed; text-align: right">Del centro<script>x()</script><img src="http://x.test/a.png"></p>']);
        self::assertSame('<p style="text-align: right">Del centro</p>', $this->layout()->footer);

        $component->call('save', ['key' => PdfLayoutBuilder::FOOTER, 'value' => '']);
        self::assertSame('<p>De la plataforma</p>', $this->layout()->footer);
    }

    public function testALongLayoutFits(): void
    {
        $this->loginAs($this->head, $this->centre);
        $component = $this->createLiveComponent('SettingsComponent', ['scope' => 'centre'], $this->client);
        $component->call('save', ['key' => PdfLayoutBuilder::FOOTER, 'value' => '<p>' . str_repeat('texto ', 500) . '</p>']);

        self::assertGreaterThan(3000, \strlen($this->layout()->footer));
    }

    public function testUploadingALogoSwitchesTheHeaderAndReplacingItDeletesTheOldOne(): void
    {
        $this->loginAs($this->head, $this->centre);
        $this->upload($this->png());
        self::assertResponseRedirects('/mi-centro/ajustes');
        $first = $this->images();
        self::assertCount(1, $first);
        self::assertStringContainsString('{logo}', $this->layout()->header);
        self::assertArrayHasKey('logo', $this->layout()->logos);

        $this->client->request('GET', '/logotipos/' . $first[0]);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');

        $this->upload($this->png(60, 20));
        $second = $this->images();
        self::assertCount(1, $second);
        self::assertNotSame($first, $second);

        $crawler = $this->client->request('GET', '/mi-centro/ajustes');
        $this->client->submit($crawler->filter('form[action$="/imagenes/reports.logo"] button[name="remove"]')->form());
        self::assertSame([], $this->images());
        self::assertSame([], $this->em->getRepository(CentreSettingValue::class)->findAll());
    }

    public function testOnlyReasonablePngAndJpegAreAccepted(): void
    {
        $this->loginAs($this->head, $this->centre);

        $svg = tempnam(sys_get_temp_dir(), 'logo');
        \assert($svg !== false);
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>x()</script></svg>');
        $this->upload($svg, 'logo.png');
        $this->client->followRedirect();
        self::assertStringContainsString('tiene que ser PNG o JPEG', (string) $this->client->getResponse()->getContent());

        $this->upload($this->png(2001, 1));
        $this->client->followRedirect();
        self::assertStringContainsString('2000 píxeles', (string) $this->client->getResponse()->getContent());
        self::assertSame([], $this->images());
    }

    public function testALogoLockedByThePlatformCannotBeChanged(): void
    {
        $this->setGlobal('reports.logo', str_repeat('a', 64), locked: true);
        $this->loginAs($this->head, $this->centre);
        $crawler = $this->client->request('GET', '/mi-centro/ajustes');
        self::assertCount(0, $crawler->filter('form[action$="/imagenes/reports.logo"]'));

        $token = $crawler->filter('form[action$="/imagenes/reports.logo_administration"] [name="_token"]')->attr('value');
        $this->client->request('POST', '/mi-centro/ajustes/imagenes/reports.logo', ['_token' => $token, 'remove' => 1]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testThoseWhoDoNotManageTheCentreCannotUpload(): void
    {
        $other = (new Teacher(new PersonName('Luis', 'Gil')))->setUsername('l.gil');
        $this->persist($other);
        $this->loginAs($other, $this->centre);

        foreach (['/mi-centro/ajustes/imagenes/reports.logo', '/admin/ajustes/imagenes/reports.logo'] as $url) {
            $this->client->request('POST', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testATallHeaderPushesTheContentDown(): void
    {
        $pdf = self::getContainer()->get(PdfService::class);
        \assert($pdf instanceof PdfService);

        // El mismo contenido (vale cualquier plantilla con texto) con un encabezado normal y con uno que ocupa casi toda la página.
        $pages = function (string $header) use ($pdf): int {
            $content = (string) $pdf->renderPdf('maintenance/index.html.twig', ['signed_in' => false], 'x.pdf', new PdfLayout($header, '<p>Pie</p>', []))->getContent();
            self::assertStringStartsWith('%PDF-', $content);

            return (int) preg_match_all('#/Type /Page\b(?!s)#', $content);
        };

        self::assertGreaterThan($pages('<p>Una línea</p>'), $pages(str_repeat('<p>Una línea</p>', 42)));
    }
}
