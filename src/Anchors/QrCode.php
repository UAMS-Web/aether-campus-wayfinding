<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Anchors;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use GdImage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A QR code start point's printable image: the code for its address, with the
 * place's name printed under it, as SVG or PNG.
 *
 * The code is drawn by `bacon/bacon-qr-code` with its standard four-module
 * quiet zone, in a square `size` pixels wide; the name sits in a band under
 * it, a sixth of the size tall, so the code itself is never covered.
 */
final class QrCode
{
    /**
     * The smallest size, in pixels, a code is drawn at.
     */
    public const int MIN_SIZE = 128;

    /**
     * The largest size, in pixels, a code is drawn at.
     */
    public const int MAX_SIZE = 2400;

    /**
     * The size used when none is given.
     */
    public const int DEFAULT_SIZE = 600;

    /**
     * The image as SVG, with a title naming the place for assistive technology.
     *
     * @param  string  $url  The address the code holds.
     * @param  string  $name  The place's name, printed under the code.
     * @param  int  $size  The code's width in pixels, kept within the limits.
     */
    public static function svg(string $url, string $name, int $size): string
    {
        // Draw the code, then drop its XML declaration so it can sit inside the image
        $size = self::size($size);
        $code = new Writer(new ImageRenderer(new RendererStyle($size, 4), new SvgImageBackEnd))->writeString($url);
        $code = (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $code);

        // Size the name to fit the band, smaller for a long name
        $band = self::band($size);
        $height = $size + $band;
        $fontSize = round(min($band * 0.5, $size * 1.6 / max(1, mb_strlen($name))), 1);
        $title = e('QR code for '.$name.': '.$url);

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="'.$size.'" height="'.$height.'" viewBox="0 0 '.$size.' '.$height.'" role="img" aria-labelledby="qr-title">'
            .'<title id="qr-title">'.$title.'</title>'
            .'<rect x="0" y="0" width="'.$size.'" height="'.$height.'" fill="#ffffff"/>'
            .$code
            .'<text x="'.($size / 2).'" y="'.round($size + $band * 0.6, 1).'" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="'.$fontSize.'" fill="#000000">'.e($name).'</text>'
            .'</svg>'."\n";
    }

    /**
     * The image as PNG, with the name drawn in the band under the code.
     *
     * The name is drawn in GD's built-in font, so letters outside ASCII are
     * written in their nearest ASCII form.
     *
     * @param  string  $url  The address the code holds.
     * @param  string  $name  The place's name, printed under the code.
     * @param  int  $size  The code's width in pixels, kept within the limits.
     *
     * @throws RuntimeException When GD cannot read or write the image.
     */
    public static function png(string $url, string $name, int $size): string
    {
        // Draw the code, and a white image a band taller to hold it and the name
        $size = self::size($size);
        $band = self::band($size);
        $code = imagecreatefromstring(new Writer(new GDLibRenderer($size, 4))->writeString($url));
        $image = imagecreatetruecolor(max(1, $size), max(1, $size + $band));
        if (! $code instanceof GdImage || ! $image instanceof GdImage) {
            throw new RuntimeException('GD could not make the QR code image.');
        }
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        imagefill($image, 0, 0, $white);
        imagecopy($image, $code, 0, 0, 0, 0, $size, $size);

        // Write the name small, then scale it to fit the band, centered
        $text = Str::ascii($name);
        $font = 5;
        $textWidth = max(1, strlen($text) * imagefontwidth($font));
        $textHeight = max(1, imagefontheight($font));
        $label = imagecreatetruecolor($textWidth, $textHeight);
        if (! $label instanceof GdImage) {
            throw new RuntimeException('GD could not make the name image.');
        }
        imagefill($label, 0, 0, (int) imagecolorallocate($label, 255, 255, 255));
        imagestring($label, $font, 0, 0, $text, (int) imagecolorallocate($label, 0, 0, 0));
        $scale = min($size * 0.9 / $textWidth, $band * 0.6 / $textHeight);
        $width = max(1, (int) round($textWidth * $scale));
        $height = max(1, (int) round($textHeight * $scale));
        imagecopyresampled($image, $label, intdiv($size - $width, 2), $size + intdiv($band - $height, 2), 0, 0, $width, $height, $textWidth, $textHeight);

        // Encode the result
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * A size kept within the limits.
     *
     * @param  int  $size  The size asked for.
     */
    public static function size(int $size): int
    {
        return max(self::MIN_SIZE, min(self::MAX_SIZE, $size));
    }

    /**
     * The height of the band under the code that holds the name.
     *
     * @param  int  $size  The code's width.
     */
    public static function band(int $size): int
    {
        return (int) round($size / 6);
    }
}
