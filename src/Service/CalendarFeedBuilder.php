<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\EducationalCentre;
use App\Entity\Programme;
use App\Entity\Stay;
use App\Entity\Teacher;
use App\Repository\StayRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Las estancias del curso activo que ve un docente, como documento iCalendar (RFC 5545). Son las mismas que en la pantalla
 * del calendario. No incluye nombres de estudiantes ni de empresas: la dirección se copia en servicios ajenos al centro.
 */
final class CalendarFeedBuilder
{
    public function __construct(
        private readonly StayRepository $stays,
        private readonly ClockInterface $clock,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
    ) {}

    public function build(Teacher $teacher, EducationalCentre $centre): string
    {
        $year = $centre->getActiveAcademicYear();
        /** @var list<Stay> $stays */
        $stays = $year === null ? [] : $this->stays->createByCentreFilteredQuery($year, viewer: $teacher)->getResult();
        $this->stays->hydrateLevels($stays);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Nexo FP//Estancias//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $this->escape($this->translator->trans('feed.name', ['%centre%' => $centre->getName()], 'calendar')),
            'REFRESH-INTERVAL;VALUE=DURATION:PT12H',
            'X-PUBLISHED-TTL:PT12H',
        ];
        $stamp = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        foreach ($stays as $stay) {
            array_push($lines, ...$this->event($stay, $stamp));
        }
        $lines[] = 'END:VCALENDAR';

        return implode('', array_map(fn (string $line): string => $this->fold($line) . "\r\n", $lines));
    }

    /** @return list<string> */
    private function event(Stay $stay, string $stamp): array
    {
        $programmes = array_map(static fn (Programme $programme): string => $programme->getName(), $stay->getProgrammes()->toArray());

        return [
            'BEGIN:VEVENT',
            // Fijo: al refrescar, la aplicación de calendario actualiza el evento en vez de duplicarlo.
            'UID:stay-' . $stay->getId()->toRfc4122() . '@nexo-fp',
            'DTSTAMP:' . $stamp,
            'DTSTART;VALUE=DATE:' . $stay->getStartDate()->format('Ymd'),
            // En los eventos de día completo el final no se incluye.
            'DTEND;VALUE=DATE:' . $stay->getEndDate()->modify('+1 day')->format('Ymd'),
            'SUMMARY:' . $this->escape($stay->getName()),
            'DESCRIPTION:' . $this->escape(implode("\n", $programmes)),
            'URL:' . $this->urlGenerator->generate('app_stays_show', ['id' => $stay->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL),
            // Dura semanas: no debe marcar a nadie como ocupado.
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
        ];
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /** Cada línea mide como mucho 75 octetos; sigue en la siguiente tras un espacio, sin partir un carácter. */
    private function fold(string $line): string
    {
        $folded = '';
        $length = 0;
        foreach (mb_str_split($line) as $char) {
            if ($length + \strlen($char) > 75) {
                $folded .= "\r\n ";
                $length  = 1;
            }
            $folded .= $char;
            $length += \strlen($char);
        }

        return $folded;
    }
}
