<?php

declare(strict_types=1);

namespace App\HtmlSanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Del atributo `style` conserva solo la alineación, que es lo único que escribe en él el editor de texto con formato.
 * El saneador de Symfony admite o descarta el atributo entero, sin mirar sus propiedades: cualquier otra declaración
 * (una imagen de fondo que delate la visita, un bloque que tape la página…) se queda aquí.
 */
final class RichTextAlignAttributeSanitizer implements AttributeSanitizerInterface
{
    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return ['p', 'h2'];
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if (preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/i', $value, $matches) !== 1) {
            return null;
        }

        return 'text-align: ' . strtolower($matches[1]);
    }
}
