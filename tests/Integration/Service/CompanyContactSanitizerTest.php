<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Service\CompanyWorkbook;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/** Qué queda del HTML de la información de contacto de una empresa al guardarlo. */
final class CompanyContactSanitizerTest extends KernelTestCase
{
    #[DataProvider('html')]
    public function testSanitizer(string $input, string $expected): void
    {
        /** @var HtmlSanitizerInterface $sanitizer */
        $sanitizer = self::getContainer()->get('html_sanitizer.sanitizer.app.company_contact');

        self::assertSame($expected, $sanitizer->sanitize($input));
    }

    /** @return iterable<string, array{string, string}> */
    public static function html(): iterable
    {
        yield 'lista con viñetas' => ['<ul><li><p>Uno</p></li></ul>', '<ul><li><p>Uno</p></li></ul>'];
        yield 'alineación' => ['<p style="text-align: center">Hola</p>', '<p style="text-align: center">Hola</p>'];
        yield 'alineación entre otras declaraciones' => ['<h2 style="position:fixed; text-align:right; color:red">T</h2>', '<h2 style="text-align: right">T</h2>'];
        yield 'estilo ajeno' => ['<p style="background:url(https://example.com/x)">Hola</p>', '<p>Hola</p>'];
        yield 'propiedad parecida' => ['<p style="x-text-align: center">Hola</p>', '<p>Hola</p>'];
        yield 'clases e identificadores' => ['<p class="fixed inset-0" id="x">Hola</p>', '<p>Hola</p>'];
        yield 'tabla del editor' => [
            '<table style="min-width: 50px"><colgroup><col style="min-width: 25px"></colgroup><tbody><tr><th colspan="2" rowspan="1"><p>A</p></th></tr><tr><td style="color:red"><p>B</p></td><td><p>C</p></td></tr></tbody></table>',
            '<table><tbody><tr><th colspan="2" rowspan="1"><p>A</p></th></tr><tr><td><p>B</p></td><td><p>C</p></td></tr></tbody></table>',
        ];
        yield 'enlace peligroso' => ['<a href="javascript:alert(1)">x</a>', '<a rel="noopener noreferrer">x</a>'];
        yield 'script' => ['<p>a<script>alert(1)</script></p>', '<p>a</p>'];
    }

    public function testATableIsExportedToExcelOneRowPerLine(): void
    {
        $html = '<p>Contactos</p><table><tbody><tr><th><p>Nombre</p></th><th><p>Teléfono</p></th></tr><tr><td><p>Ana</p></td><td><p>954</p></td></tr></tbody></table><p>Fin</p>';

        self::assertSame("Contactos\nNombre | Teléfono\nAna | 954\nFin", CompanyWorkbook::htmlToPlainText($html));
    }
}
