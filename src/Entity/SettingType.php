<?php

declare(strict_types=1);

namespace App\Entity;

enum SettingType: string
{
    case String  = 'string';
    case Integer = 'integer';
    case Boolean = 'boolean';
    /** Una de las opciones de SettingDefinition::getChoices(). */
    case Choice  = 'choice';
    /** El encabezado o el pie de los informes: HTML de su editor. Vacío, el de fábrica (App\Service\Pdf\PdfLayoutBuilder). */
    case Layout  = 'layout';
    /** El hash de una SettingImage. No se escribe a mano: se sube (SettingImageController). */
    case Image   = 'image';

    /** El valor guardado, con su tipo de PHP. */
    public function cast(string $raw): bool|int|string
    {
        return match ($this) {
            self::Boolean => $raw === 'true',
            self::Integer => (int) $raw,
            default       => $raw,
        };
    }
}
