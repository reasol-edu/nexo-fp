<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Teacher;

/** Una sustitución que no se puede registrar. El mensaje es la clave de su explicación (dominio `admin`). */
final class TeacherReplacementException extends \RuntimeException
{
    public const string INVALID_SUBSTITUTE     = 'centre_teachers.replace.error.required';
    public const string ALREADY_REPLACED       = 'centre_teachers.replace.error.already_replaced';
    public const string REPLACED_IS_SUBSTITUTE = 'centre_teachers.replace.error.replaced_is_substitute';
    public const string SUBSTITUTE_IS_REPLACED = 'centre_teachers.replace.error.substitute_is_replaced';
    public const string YEAR_CHANGED           = 'centre_teachers.replace.error.year_changed';

    public function __construct(string $key, private readonly ?Teacher $teacher = null, private readonly ?Teacher $other = null)
    {
        parent::__construct($key);
    }

    /** @return array<string, string> */
    public function parameters(): array
    {
        return [
            '%name%'  => $this->teacher?->getName()->full() ?? '',
            '%other%' => $this->other?->getName()->full() ?? '',
        ];
    }
}
