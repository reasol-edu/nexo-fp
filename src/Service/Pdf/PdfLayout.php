<?php

declare(strict_types=1);

namespace App\Service\Pdf;

/**
 * El encabezado y el pie de un informe: HTML ya saneado con marcadores ({centre_name}, {page}, {logo}…), lo que vale cada uno y
 * los logotipos. Lo prepara PdfLayoutBuilder y lo dibuja PdfService.
 */
final readonly class PdfLayout
{
    /**
     * @param array<string, string> $values marcador (sin llaves) => texto
     * @param array<string, Logo>   $logos  marcador (sin llaves) => logotipo
     */
    public function __construct(
        public string $header,
        public string $footer,
        public array $values,
        public array $logos = [],
    ) {}
}
