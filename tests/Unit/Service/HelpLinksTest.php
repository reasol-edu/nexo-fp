<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\HelpLinks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HelpLinksTest extends TestCase
{
    #[DataProvider('targets')]
    public function testEveryTargetExistsInTheManual(string $chapter, string $anchor): void
    {
        $file = \dirname(__DIR__, 3) . "/docs/manual/$chapter.md";
        self::assertFileExists($file);
        if ($anchor === '') {
            return;
        }

        preg_match_all('/^#{1,6} +(.+?)(?: *\{#([\w-]+)\})? *$/m', (string) file_get_contents($file), $headings, PREG_SET_ORDER);
        $anchors = array_map(static fn (array $h): string => $h[2] ?? self::slug($h[1]), $headings);
        self::assertContains($anchor, $anchors);
    }

    /** @return iterable<string, array{string, string}> */
    public static function targets(): iterable
    {
        yield from HelpLinks::MAP;
    }

    public function testTheLongestPrefixWinsAndTheRestGoToTheCover(): void
    {
        $help = new HelpLinks('https://manual.example.org');

        self::assertSame('https://manual.example.org/13-pantallas-de-la-aplicacion.html#empresas', $help->urlForRoute('app_companies_edit'));
        self::assertSame('https://manual.example.org/13-pantallas-de-la-aplicacion.html#historial-de-cambios', $help->urlForRoute('app_companies_history'));
        self::assertSame('https://manual.example.org/15-ajustes-personales.html', $help->urlForRoute('app_profile_settings'));
        self::assertSame('https://manual.example.org/', $help->urlForRoute('app_staysx'));
        self::assertSame('https://manual.example.org/', $help->urlForRoute(null));
    }

    /** El ancla que MkDocs genera para un título (markdown.extensions.toc.slugify). */
    private static function slug(string $title): string
    {
        $ascii = preg_replace('/[^\x00-\x7F]/', '', (string) \Normalizer::normalize($title, \Normalizer::FORM_KD));

        return (string) preg_replace('/[-\s]+/', '-', strtolower(trim((string) preg_replace('/[^\w\s-]/', '', (string) $ascii))));
    }
}
