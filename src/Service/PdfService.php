<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Pdf\PdfLayout;
use App\Service\Pdf\PdfLayoutRenderer;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\MpdfException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

class PdfService
{
    /** Clave de fuente en mPDF: minúsculas y sin espacios, como las que trae el propio mPDF (dejavusans…). */
    private const FONT_NAME = 'sourcesanspro';

    /** Milímetros: a los lados, del borde del papel al encabezado y al pie, y de estos al contenido. */
    private const int MARGIN_SIDE    = 12;
    private const int MARGIN_EDGE    = 6;
    private const int MARGIN_CONTENT = 4;
    private const int PAGE_WIDTH     = 297;

    public function __construct(
        private readonly Environment $twig,
        private readonly PdfLayoutRenderer $layoutRenderer,
        #[Autowire('%kernel.project_dir%/config/pdf/fonts')]
        private readonly string $fontDir,
    ) {}

    /**
     * Un informe en A4 apaisado con el encabezado y el pie configurados. El contenido empieza y acaba donde ellos le dejan,
     * midan lo que midan.
     *
     * @param array<string, mixed> $context
     * @throws MpdfException
     */
    public function renderPdf(string $template, array $context, string $filename, PdfLayout $layout): Response
    {
        $width  = self::PAGE_WIDTH - 2 * self::MARGIN_SIDE;
        $header = $this->layoutRenderer->render($layout->header, $layout->values, $layout->logos, $width, 9);
        $footer = $this->layoutRenderer->render($layout->footer, $layout->values, $layout->logos, $width, 8);

        $mpdf = $this->newDocument([
            'margin_top'    => self::MARGIN_EDGE + $this->heightOf($header) + self::MARGIN_CONTENT,
            'margin_bottom' => self::MARGIN_EDGE + $this->heightOf($footer) + self::MARGIN_CONTENT,
            'margin_header' => self::MARGIN_EDGE,
            'margin_footer' => self::MARGIN_EDGE,
        ]);

        $mpdf->SetTitle($filename);
        $mpdf->SetHTMLHeader($header);
        $mpdf->SetHTMLFooter($footer);
        $mpdf->WriteHTML($this->twig->render($template, $context));

        $content = $mpdf->Output('', 'S');

        return new Response($content, Response::HTTP_OK, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    /**
     * @param array<string, float|int> $margins
     * @throws MpdfException
     */
    private function newDocument(array $margins): Mpdf
    {
        return new Mpdf($margins + $this->fontConfig() + [
            'mode'         => 'utf-8',
            'format'       => 'A4-L',
            'margin_left'  => self::MARGIN_SIDE,
            'margin_right' => self::MARGIN_SIDE,
        ]);
    }

    /** Los milímetros que ocupa en vertical, dibujándolo en un documento aparte. */
    private function heightOf(string $html): float
    {
        $mpdf = $this->newDocument(['margin_top' => 0, 'margin_bottom' => 0]);
        $mpdf->WriteHTML($html);

        return (float) $mpdf->y;
    }

    /**
     * Registra Source Sans Pro (config/pdf/fonts/) como fuente propia de mPDF y la fija como la
     * predeterminada del documento, de modo que todos los PDF la usan sin que cada plantilla tenga
     * que pedirla (templates/pdf/_styles.html.twig también la nombra de forma explícita).
     *
     * Sustituye a DejaVu Sans, la fuente por defecto de mPDF: es más legible a tamaños pequeños y
     * mucho más estrecha, lo que permite más texto por línea sin reducir el cuerpo de letra.
     *
     * @return array<string, mixed>
     */
    private function fontConfig(): array
    {
        $configDefaults = (new ConfigVariables())->getDefaults();
        $fontDefaults   = (new FontVariables())->getDefaults();

        $fontDirs = \is_array($configDefaults) && \is_array($configDefaults['fontDir'] ?? null) ? $configDefaults['fontDir'] : [];
        $fontData = \is_array($fontDefaults) && \is_array($fontDefaults['fontdata'] ?? null) ? $fontDefaults['fontdata'] : [];

        return [
            'fontDir'      => array_merge($fontDirs, [$this->fontDir]),
            'fontdata'     => $fontData + [
                self::FONT_NAME => [
                    'R'  => 'SourceSansPro-Regular.ttf',
                    'B'  => 'SourceSansPro-Bold.ttf',
                    'I'  => 'SourceSansPro-It.ttf',
                    'BI' => 'SourceSansPro-BoldIt.ttf',
                ],
            ],
            'default_font' => self::FONT_NAME,
        ];
    }
}
