<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\AcademicYear;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AcademicYearNameTest extends TestCase
{
    #[DataProvider('days')]
    public function testANewCentreStartsInTheYearInProgressUntilJune(string $today, string $expected): void
    {
        self::assertSame($expected, AcademicYear::nameForNewCentre(new \DateTimeImmutable($today)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function days(): iterable
    {
        yield 'enero'      => ['2027-01-01', '2026-2027'];
        yield 'junio'      => ['2027-06-30', '2026-2027'];
        yield 'julio'      => ['2027-07-01', '2027-2028'];
        yield 'septiembre' => ['2027-09-15', '2027-2028'];
        yield 'diciembre'  => ['2027-12-31', '2027-2028'];
    }
}
