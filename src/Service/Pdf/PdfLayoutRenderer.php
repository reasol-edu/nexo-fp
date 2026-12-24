<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;
use Dom\XPath;

/**
 * Convierte el HTML de un encabezado o un pie en el que entiende mPDF, que no admite todo lo que escribe el editor: calcula el
 * ancho de cada celda (también con celdas combinadas), pasa los estilos a la celda y sustituye los marcadores.
 */
final class PdfLayoutRenderer
{
    private const int MAX_COLUMNS = 12;

    /** Lo que ocupa el relleno horizontal de una celda. */
    private const float CELL_PADDING_MM = 3;

    /** Los marcadores que rellena mPDF al terminar el documento. */
    private const array PAGE_FIELDS = ['page' => '{PAGENO}', 'pages' => '{nbpg}'];

    /**
     * @param array<string, string> $values
     * @param array<string, Logo>   $logos
     */
    public function render(string $html, array $values, array $logos, float $widthMm, float $fontSizePt): string
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html><body>' . $html, \LIBXML_NOERROR, 'UTF-8');
        $body     = $document->body ?? throw new \LogicException('Un documento HTML siempre tiene cuerpo.');

        // No un WeakMap: PHP crea un objeto nuevo por nodo cuando nadie guarda el anterior, y se perderían.
        /** @var \SplObjectStorage<Element, float> $rooms */
        $rooms = new \SplObjectStorage();
        foreach ($body->querySelectorAll('table') as $table) {
            $this->layOut($table, $widthMm, $rooms);
        }
        foreach ($body->querySelectorAll('p') as $paragraph) {
            $this->style($paragraph, ['margin' => '0']);
            if (trim((string) $paragraph->textContent) === '') {
                $paragraph->textContent = "\u{A0}";   // un párrafo vacío también ocupa su línea
            }
        }
        foreach (iterator_to_array((new XPath($document))->query('//text()')) as $text) {
            if ($text instanceof Text) {
                $cell = $text->parentElement?->closest('td, th');
                $this->fill($document, $text, $values, $logos, $cell !== null && $rooms->offsetExists($cell) ? $rooms[$cell] : $widthMm);
            }
        }

        return \sprintf('<div style="font-family: sourcesanspro, sans-serif; font-size: %.1Fpt; color: #1f2937">%s</div>', $fontSizePt, $body->innerHTML);
    }

    /** @param \SplObjectStorage<Element, float> $rooms se rellena con los milímetros útiles de cada celda */
    private function layOut(Element $table, float $widthMm, \SplObjectStorage $rooms): void
    {
        $taken   = [];
        $placed  = [];
        $columns = 0;
        foreach ($table->querySelectorAll('tr') as $r => $row) {
            $c = 0;
            foreach ($row->querySelectorAll('td, th') as $cell) {
                while (isset($taken[$r][$c])) {
                    ++$c;
                }
                $span = max(1, (int) $cell->getAttribute('colspan'));
                if ($c + $span > self::MAX_COLUMNS) {
                    $cell->remove();
                    continue;
                }
                for ($i = 0; $i < max(1, (int) $cell->getAttribute('rowspan')); ++$i) {
                    for ($j = 0; $j < $span; ++$j) {
                        $taken[$r + $i][$c + $j] = true;
                    }
                }
                $placed[] = [$cell, $c, $span];
                $c       += $span;
                $columns  = max($columns, $c);
            }
        }

        $widths = $this->columnWidths($table, $columns);
        foreach ($placed as [$cell, $column, $span]) {
            $share        = array_sum(\array_slice($widths, $column, $span));
            $rooms[$cell] = $share * $widthMm - self::CELL_PADDING_MM;
            $current      = $this->styles($cell);
            $paragraph    = $cell->querySelector('p');
            $this->style($cell, [
                'width'          => \sprintf('%.2F%%', $share * 100),
                'padding'        => '3px 5px',
                'border'         => isset($current['border']) ? '0.5pt solid #555555' : 'none',
                'vertical-align' => $current['vertical-align'] ?? 'middle',
                // mPDF alinea por la celda y no por sus párrafos: manda el primero.
                'text-align'     => $paragraph === null ? 'left' : ($this->styles($paragraph)['text-align'] ?? 'left'),
            ]);
            $cell->removeAttribute('colwidth');
        }
        foreach ($table->querySelectorAll('colgroup') as $group) {
            $group->remove();
        }
        $this->style($table, ['width' => '100%', 'border-collapse' => 'collapse']);
    }

    /**
     * La parte del ancho de cada columna: la que se le dio en el editor o, si falta alguna, todas iguales.
     *
     * @return list<float>
     */
    private function columnWidths(Element $table, int $columns): array
    {
        $widths = [];
        foreach ($table->querySelectorAll('col') as $col) {
            $widths[] = (float) ($this->styles($col)['width'] ?? 0);
        }
        if (\count($widths) !== $columns || \in_array(0.0, $widths, true)) {
            $widths = [];
            foreach ($table->querySelector('tr')?->querySelectorAll('td, th') ?? [] as $cell) {
                array_push($widths, ...array_map(floatval(...), explode(',', (string) $cell->getAttribute('colwidth'))));
            }
        }
        $total = array_sum($widths);

        return \count($widths) !== $columns || \in_array(0.0, $widths, true)
            ? array_fill(0, $columns, 1 / max(1, $columns))
            : array_map(static fn (float $width): float => $width / $total, $widths);
    }

    /**
     * @param array<string, string> $values
     * @param array<string, Logo>   $logos
     */
    private function fill(HTMLDocument $document, Text $text, array $values, array $logos, float $roomMm): void
    {
        $pieces = preg_split('/\{(\w+)\}/', $text->data, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [];
        if (\count($pieces) < 2) {
            return;
        }

        $html = '';
        foreach ($pieces as $i => $piece) {
            $html .= match (true) {
                $i % 2 === 0                      => htmlspecialchars($piece),
                isset($logos[$piece])             => $logos[$piece]->toHtml($roomMm),
                isset(self::PAGE_FIELDS[$piece])  => self::PAGE_FIELDS[$piece],
                \array_key_exists($piece, PdfLayoutBuilder::LOGOS) => '',
                default                           => htmlspecialchars($values[$piece] ?? '{' . $piece . '}'),
            };
        }

        $holder            = $document->createElement('div');
        $holder->innerHTML = $html;
        $text->replaceWith(...iterator_to_array($holder->childNodes));
    }

    /** @return array<string, string> */
    private function styles(Element $element): array
    {
        $styles = [];
        foreach (explode(';', (string) $element->getAttribute('style')) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (isset($parts[1])) {
                $styles[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $styles;
    }

    /** @param array<string, string> $changes */
    private function style(Element $element, array $changes): void
    {
        $css = '';
        foreach ($changes + $this->styles($element) as $property => $value) {
            $css .= $property . ': ' . $value . '; ';
        }
        $element->setAttribute('style', rtrim($css));
    }
}
