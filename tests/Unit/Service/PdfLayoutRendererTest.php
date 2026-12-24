<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\SettingImage;
use App\Service\Pdf\Logo;
use App\Service\Pdf\PdfLayoutRenderer;
use PHPUnit\Framework\TestCase;

final class PdfLayoutRendererTest extends TestCase
{
    /** @param array<string, string> $values */
    private function render(string $html, array $values = [], bool $withLogo = false): string
    {
        $logos = [];
        if ($withLogo) {
            $canvas = imagecreatetruecolor(400, 100);
            ob_start();
            imagepng($canvas);
            $logos['logo'] = Logo::fromImage(new SettingImage((string) ob_get_clean(), 'image/png')) ?? self::fail('La imagen de prueba no vale.');
        }

        return (new PdfLayoutRenderer())->render($html, $values, $logos, 200, 9);
    }

    public function testFieldsAreFilledAndTheirValuesEscaped(): void
    {
        $html = $this->render('<p>{title} · {page}/{pages} · {desconocido}</p>', ['title' => 'A <b>{page}</b> & B']);

        self::assertStringContainsString('A &lt;b&gt;{page}&lt;/b&gt; &amp; B · {PAGENO}/{nbpg} · {desconocido}', $html);
    }

    public function testTheWidthOfMergedCellsIsTheSumOfTheirColumns(): void
    {
        $html = $this->render('<table><tbody>'
            . '<tr><td rowspan="2" colwidth="100"><p>a</p></td><td colspan="2" colwidth="100,200"><p style="text-align: right">b</p></td></tr>'
            . '<tr><td><p>c</p></td><td style="border: 1px solid #555555"><p>d</p></td></tr>'
            . '</tbody></table>');

        preg_match_all('/<td[^>]*style="width: ([\d.]+)%[^"]*?border: (\w+)[^"]*?text-align: (\w+)/', $html, $cells);
        self::assertSame(['25.00', '75.00', '25.00', '50.00'], $cells[1]);
        self::assertSame(['none', 'none', 'none', '0'], $cells[2]);
        self::assertSame(['left', 'right', 'left', 'left'], $cells[3]);
        self::assertStringNotContainsString('colwidth', $html);
    }

    public function testALogoShrinksToFitItsCell(): void
    {
        self::assertStringContainsString('width: 50.00mm; height: 12.50mm', $this->render('<p>{logo}</p>', withLogo: true));

        $narrow = $this->render('<table><tbody><tr><td colwidth="10"><p>{logo}</p></td><td colwidth="90"><p>x</p></td></tr></tbody></table>', withLogo: true);
        self::assertStringContainsString('width: 17.00mm; height: 4.25mm', $narrow);
    }

    public function testAMissingLogoLeavesNothing(): void
    {
        self::assertStringNotContainsString('logo', $this->render('<p>{logo}{logo2}</p>'));
    }
}
