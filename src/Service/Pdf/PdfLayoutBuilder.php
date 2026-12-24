<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\EducationalCentre;
use App\Repository\SettingImageRepository;
use App\Service\AppSettingsInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El encabezado y el pie comunes a todos los informes PDF, según los ajustes de la plataforma y del centro. El encabezado es
 * uno u otro según haya algún logotipo. Los de fábrica no se guardan: se componen aquí con textos traducidos.
 *
 * Marcadores: {title}, {centre_name}, {city}, {academic_year}, {current_date}, {current_time}, {page}, {pages} y los de LOGOS.
 */
final class PdfLayoutBuilder
{
    public const string HEADER       = 'reports.header';
    public const string HEADER_LOGOS = 'reports.header_logos';
    public const string FOOTER       = 'reports.footer';

    /** Marcador => ajuste con su imagen. */
    public const array LOGOS = ['logo' => 'reports.logo', 'logo2' => 'reports.logo_administration'];

    private const string CELL = 'border: 1px solid #555555; text-align: center';

    public function __construct(
        private readonly AppSettingsInterface $settings,
        private readonly SettingImageRepository $images,
        #[Autowire(service: 'html_sanitizer.sanitizer.app.report_layout')]
        private readonly HtmlSanitizerInterface $sanitizer,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        #[Autowire('%app.name%')]
        private readonly string $appName,
    ) {}

    public function build(EducationalCentre $centre, string $title, string $academicYear): PdfLayout
    {
        $settings = $this->settings->getManyForCentre([self::HEADER, self::HEADER_LOGOS, self::FOOTER, ...array_values(self::LOGOS)], $centre);

        $logos = [];
        foreach (self::LOGOS as $marker => $key) {
            $image = $this->images->findByHash($this->text($settings[$key]));
            $logo  = $image === null ? null : Logo::fromImage($image);
            if ($logo !== null) {
                $logos[$marker] = $logo;
            }
        }
        $header = $logos === [] ? self::HEADER : self::HEADER_LOGOS;

        return new PdfLayout(
            $this->sanitizer->sanitize($this->text($settings[$header]) ?: $this->defaultFor($header)),
            $this->sanitizer->sanitize($this->text($settings[self::FOOTER]) ?: $this->defaultFor(self::FOOTER)),
            ['title' => $title] + $this->values($centre, $academicYear),
            $logos,
        );
    }

    /** El de fábrica: el que se usa mientras nadie escriba otro. */
    public function defaultFor(string $key): string
    {
        return match ($key) {
            self::HEADER       => $this->defaultHeader(false),
            self::HEADER_LOGOS => $this->defaultHeader(true),
            self::FOOTER       => '<p><span style="color: #6b7280">' . $this->trans('layout.default.footer', ['%app%' => $this->appName]) . '</span></p>',
            default            => '',
        };
    }

    /**
     * Lo que dice cada marcador en la vista previa del editor: datos del centro o, en los ajustes globales, de uno de ejemplo.
     * De los logotipos, el hash de su imagen, o '' si no hay.
     *
     * @return array<string, string>
     */
    public function sample(?EducationalCentre $centre): array
    {
        $now    = $this->clock->now();
        $start  = (int) $now->format('Y') - ((int) $now->format('n') < 9 ? 1 : 0);
        $sample = ['title' => $this->trans('layout.sample.title'), 'page' => '1', 'pages' => '3']
            + $this->values($centre, $centre?->getActiveAcademicYear()?->getName() ?? $start . '-' . ($start + 1));

        foreach (self::LOGOS as $marker => $key) {
            $sample[$marker] = $this->text($centre === null ? $this->settings->getGlobal($key) : $this->settings->getForCentre($key, $centre));
        }

        return $sample;
    }

    /** @return array<string, string> */
    private function values(?EducationalCentre $centre, string $academicYear): array
    {
        $now = $this->clock->now();

        return [
            'centre_name'   => $centre?->getName() ?? $this->trans('layout.sample.centre_name'),
            'city'          => $centre?->getCity() ?? $this->trans('layout.sample.city'),
            'academic_year' => $academicYear,
            'current_date'  => $now->format('d/m/Y'),
            'current_time'  => $now->format('H:i'),
        ];
    }

    /** Centro, título, curso y página, con los logotipos a los lados si los hay. */
    private function defaultHeader(bool $withLogos): string
    {
        $cell = static fn (string $content, string $attributes = '', string $style = ''): string => '<td ' . $attributes . ' style="' . self::CELL . $style . '"><p style="text-align: center">' . $content . '</p></td>';
        $logo = static fn (string $marker): string => $withLogos ? $cell('{' . $marker . '}', 'rowspan="3" colwidth="130"') : '';

        $width = $withLogos ? 190 : 320;   // en píxeles del editor: en el papel cuentan solo las proporciones

        return '<table><tbody>'
            . '<tr>' . $logo('logo') . $cell('<strong>{centre_name} · {city}</strong>', "colspan=\"2\" colwidth=\"$width,$width\"", '; background-color: #f3f0fb') . $logo('logo2') . '</tr>'
            . '<tr>' . $cell('<strong>{title}</strong>', "colspan=\"2\" colwidth=\"$width,$width\"") . '</tr>'
            . '<tr>' . $cell($this->trans('layout.default.academic_year'), "colwidth=\"$width\"") . $cell($this->trans('layout.default.page'), "colwidth=\"$width\"") . '</tr>'
            . '</tbody></table>';
    }

    /** @param array<string, string> $parameters */
    private function trans(string $id, array $parameters = []): string
    {
        return $this->translator->trans($id, $parameters, 'settings');
    }

    private function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
