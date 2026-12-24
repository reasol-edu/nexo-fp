<?php

declare(strict_types=1);

namespace App\HtmlSanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Deja en el encabezado y el pie de los informes solo el formato que escribe su editor: cada declaración de `style` se compara
 * con una lista de propiedades y el patrón de su valor, y las demás (url(), position…) se descartan.
 */
final class ReportLayoutAttributeSanitizer implements AttributeSanitizerInterface
{
    private const string COLOUR = '#[0-9a-f]{3}(?:[0-9a-f]{3})?|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)';

    /** @var array<string, string> propiedad => patrón del valor entero */
    private const array STYLES = [
        'text-align'       => 'left|center|right|justify',
        'vertical-align'   => 'top|middle|bottom',
        'color'            => self::COLOUR,
        'background-color' => self::COLOUR,
        'font-size'        => '\d{1,2}(?:\.\d+)?pt',
        'width'            => '\d{1,4}(?:\.\d+)?(?:px|%)',
        'border'           => '1px solid (?:' . self::COLOUR . ')',
    ];

    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return ['col', 'td', 'th', 'p', 'span'];
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['style', 'colspan', 'rowspan', 'colwidth'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if ($attribute === 'colspan' || $attribute === 'rowspan') {
            return preg_match('/^[1-9]\d?$/', $value) === 1 ? $value : null;
        }
        if ($attribute === 'colwidth') {
            return preg_match('/^\d{1,4}(?:,\d{1,4})*$/', $value) === 1 ? $value : null;
        }

        $kept = [];
        foreach (explode(';', $value) as $declaration) {
            [$property, $content] = array_map(trim(...), explode(':', $declaration, 2) + [1 => '']);
            $property             = strtolower($property);
            if (isset(self::STYLES[$property]) && preg_match('/^(?:' . self::STYLES[$property] . ')$/iD', $content) === 1) {
                $kept[$property] = $property . ': ' . $content;
            }
        }

        return $kept === [] ? null : implode('; ', $kept);
    }
}
