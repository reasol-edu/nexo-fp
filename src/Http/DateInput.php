<?php

declare(strict_types=1);

namespace App\Http;

/** Fechas recibidas de un campo `<input type="date">`. */
final class DateInput
{
    /**
     * La fecha (a medianoche), o null si no lo es. createFromFormat() por sí solo acepta días que no existen y
     * los desplaza: el 31 de febrero se guardaría como 3 de marzo sin avisar.
     */
    public static function parse(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
