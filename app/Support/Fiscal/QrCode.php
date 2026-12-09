<?php

namespace App\Support\Fiscal;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR Code em SVG, para imprimir na NFC-e sem depender de serviço externo. */
final class QrCode
{
    public static function svg(string $text, int $size = 170): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd)))->writeString($text);

        // Sem a declaração XML, para o SVG entrar direto no HTML.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }
}
