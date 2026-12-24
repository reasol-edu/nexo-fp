<?php

declare(strict_types=1);

namespace App\Service;

use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class XlsxExporter
{
    private const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * @param list<string>                                        $headers
     * @param iterable<array<int|string, string|int|float|null>> $rows
     */
    public function createResponse(string $filename, array $headers, iterable $rows): BinaryFileResponse
    {
        $tempPath = self::createTempFile();

        $writer = new Writer();
        $writer->openToFile($tempPath);

        $writer->addRow(self::textRow($headers, (new Style())->withFontBold(true)));
        foreach ($rows as $row) {
            $writer->addRow(self::textRow($row));
        }

        $writer->close();

        $response = new BinaryFileResponse($tempPath);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename);
        $response->headers->set('Content-Type', self::CONTENT_TYPE);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    /** Fichero temporal que solo puede leer el usuario del servidor (0600): los libros llevan datos personales. */
    public static function createTempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'nexo_export_');
        if ($path === false) {
            throw new \RuntimeException('No se pudo crear el fichero temporal de la exportación.');
        }

        return $path;
    }

    /**
     * Fila con todas las celdas como texto. Se evita Row::fromValues() porque interpretaría como fórmula
     * cualquier texto que empiece por «=» (un nombre, unas observaciones), que se ejecutaría al abrir el libro.
     *
     * @param array<int|string, string|int|float|null> $values
     */
    public static function textRow(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(
            static fn (string|int|float|null $value): StringCell => new StringCell((string) ($value ?? ''), $style),
            array_values($values),
        ));
    }
}
