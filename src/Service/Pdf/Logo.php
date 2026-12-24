<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\SettingImage;

/** Un logotipo que dibujar en el encabezado o el pie de un informe. */
final readonly class Logo
{
    private const float MAX_HEIGHT_MM = 16;
    private const float MAX_WIDTH_MM  = 50;

    private function __construct(
        private string $dataUri,
        private int $width,
        private int $height,
    ) {}

    public static function fromImage(SettingImage $image): ?self
    {
        $content = $image->getContent();
        $size    = @getimagesizefromstring($content);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return new self('data:' . $image->getMimeType() . ';base64,' . base64_encode($content), $size[0], $size[1]);
    }

    /** La etiqueta con el mayor tamaño que cabe, sin deformarlo, en el ancho disponible. */
    public function toHtml(float $roomMm): string
    {
        $scale = min(self::MAX_HEIGHT_MM / $this->height, max(3.0, min(self::MAX_WIDTH_MM, $roomMm)) / $this->width);

        return \sprintf('<img src="%s" style="width: %.2Fmm; height: %.2Fmm">', $this->dataUri, $this->width * $scale, $this->height * $scale);
    }
}
