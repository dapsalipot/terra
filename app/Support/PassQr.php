<?php

namespace App\Support;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use GdImage;

/**
 * The QR on a check-in pass, drawn by hand from the code's module grid so it can wear the brand instead of a stock black square.
 *
 * Still a plain QR underneath: the same data, error correction High, full-size quiet zone, dark modules on a white ground and the
 * three corner eyes kept solid, so a phone camera or the host scanner reads it exactly as before. The look only changes the
 * shape and colour of the dark parts. Drawn four times too big and scaled down, since GD has no anti-aliasing of its own.
 *
 * Pine circles for the modules, the host's brand colour on the three corner eyes, and the joinr.ph mark in the middle, over a patch
 * the error correction covers.
 */
class PassQr
{
    private const SIZE = 720;

    /** @param  string  $accent  the host's brand colour as #RRGGBB, used on the three eyes */
    public static function png(string $code, string $accent = '#5E6B44'): string
    {
        $matrix = (new Builder(
            writer: new PngWriter,
            data: $code,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 0,
            roundBlockSizeMode: RoundBlockSizeMode::None,
        ))->build()->getMatrix();

        $n = $matrix->getBlockCount();
        $quiet = 4;                                  // modules of white all round, as the QR standard asks
        $cell = intdiv(self::SIZE * 4, $n + 2 * $quiet);
        $big = $cell * ($n + 2 * $quiet);

        $im = imagecreatetruecolor($big, $big);
        $white = imagecolorallocate($im, 255, 255, 255);
        $pine = imagecolorallocate($im, 44, 56, 38);
        [$ar, $ag, $ab] = preg_match('/^#[0-9a-f]{6}$/i', $accent) ? sscanf($accent, '#%02x%02x%02x') : [94, 107, 68];
        $brand = imagecolorallocate($im, $ar, $ag, $ab);
        imagefilledrectangle($im, 0, 0, $big, $big, $white);

        $at = fn (float $modules) => (int) round(($quiet + $modules) * $cell);

        $inEye = fn (int $r, int $c) => ($r < 7 && ($c < 7 || $c >= $n - 7)) || ($r >= $n - 7 && $c < 7);
        $inBadge = fn (int $r, int $c) => abs($r - ($n - 1) / 2) <= 2 && abs($c - ($n - 1) / 2) <= 2;

        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (! $matrix->getBlockValue($r, $c) || $inEye($r, $c) || $inBadge($r, $c)) {
                    continue;
                }

                $x = $at($c);
                $y = $at($r);

                imagefilledellipse($im, $x + intdiv($cell, 2), $y + intdiv($cell, 2), (int) ($cell * 0.94), (int) ($cell * 0.94), $pine);
            }
        }

        // The three eyes: a ring and a pupil, rounder than the modules around them.
        foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$r, $c]) {
            $x = $at($c);
            $y = $at($r);
            self::rounded($im, $x, $y, 7 * $cell, 7 * $cell, (int) ($cell * 2.2), $brand);
            self::rounded($im, $x + $cell, $y + $cell, 5 * $cell, 5 * $cell, (int) ($cell * 1.5), $white);
            self::rounded($im, $x + 2 * $cell, $y + 2 * $cell, 3 * $cell, 3 * $cell, (int) ($cell * 1.4), $brand);
        }

        // The joinr.ph mark in the middle, over a white patch of five by five modules that the error correction covers.
        $mid = ($n - 1) / 2;
        self::rounded($im, $at($mid - 2), $at($mid - 2), 5 * $cell, 5 * $cell, (int) ($cell * 1.2), $white);
        $mark = imagecreatefrompng(resource_path('pass/mark.png'));
        $side = (int) ($cell * 4.4);
        imagealphablending($im, true);
        imagecopyresampled($im, $mark, $at($mid - 2) + intdiv(5 * $cell - $side, 2), $at($mid - 2) + intdiv(5 * $cell - $side, 2), 0, 0, $side, $side, imagesx($mark), imagesy($mark));

        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresampled($out, $im, 0, 0, 0, 0, self::SIZE, self::SIZE, $big, $big);

        ob_start();
        imagepng($out);

        return (string) ob_get_clean();
    }

    /** A filled rectangle with round corners of radius $r. */
    private static function rounded(GdImage $im, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        $r = min($r, intdiv(min($w, $h), 2));

        if ($r <= 0) {
            imagefilledrectangle($im, $x, $y, $x + $w - 1, $y + $h - 1, $color);

            return;
        }

        imagefilledrectangle($im, $x + $r, $y, $x + $w - $r - 1, $y + $h - 1, $color);
        imagefilledrectangle($im, $x, $y + $r, $x + $w - 1, $y + $h - $r - 1, $color);

        foreach ([[$x + $r, $y + $r], [$x + $w - $r - 1, $y + $r], [$x + $r, $y + $h - $r - 1], [$x + $w - $r - 1, $y + $h - $r - 1]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, 2 * $r, 2 * $r, $color);
        }
    }
}
