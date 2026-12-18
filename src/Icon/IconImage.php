<?php

declare(strict_types=1);

namespace GamesList\Icon;

use GdImage;

/**
 * Turns whatever a game serves as its icon into a fresh 64x64 PNG with transparency kept (a picture that is not square
 * is centred, with transparent bars). Nothing of the original is kept: no metadata and no odd chunks.
 *
 * Accepted: PNG, JPEG, GIF, WebP and BMP (whatever this PHP's GD reads) and ICO. An ICO holds several sizes; the list
 * takes its largest entry that it can decode, either PNG-encoded or an uncompressed bitmap (1, 4, 8, 24 or 32 bits).
 * Refused: anything else (SVG, for one), a picture over 1024x1024 pixels (judged from the header, before anything is
 * decoded, so a small file cannot expand into a huge picture), and a file GD cannot decode.
 */
final class IconImage
{
    public const int SIZE = 64;
    public const int MAX_SIDE = 1024;

    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** Image types by the GD flag that says this build of GD can read them. */
    private const array READABLE = [
        IMAGETYPE_PNG => IMG_PNG, IMAGETYPE_JPEG => IMG_JPG, IMAGETYPE_GIF => IMG_GIF, IMAGETYPE_WEBP => IMG_WEBP, IMAGETYPE_BMP => IMG_BMP,
    ];

    /**
     * @return string The bytes of the PNG
     * @throws IconProblem when the file is not an acceptable image
     */
    public static function toPng(string $bytes): string
    {
        $source = str_starts_with($bytes, "\x00\x00\x01\x00") ? self::fromIco($bytes) : self::decode($bytes);
        return self::fit($source);
    }

    private static function decode(string $bytes): GdImage
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw new IconProblem('The file is not an image the list reads (PNG, JPEG, GIF, WebP or ICO).');
        }
        [$width, $height, $type] = $info;
        if (!isset(self::READABLE[$type])) {
            throw new IconProblem('The file is an image type the list does not read (PNG, JPEG, GIF, WebP or ICO only).');
        }
        if ((imagetypes() & self::READABLE[$type]) === 0) {
            throw new IconProblem('This server\'s PHP cannot read that image type.');
        }
        self::checkSize($width, $height);
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new IconProblem('The image could not be decoded.');
        }
        return $image;
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function num(array $values, string $key): int
    {
        $value = $values[$key] ?? 0;
        return is_int($value) ? $value : 0;
    }

    private static function checkSize(int $width, int $height): void
    {
        if ($width < 1 || $height < 1) {
            throw new IconProblem('The image has no size.');
        }
        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            throw new IconProblem("The image is {$width}x{$height} pixels; the list takes up to " . self::MAX_SIDE . 'x' . self::MAX_SIDE . '.');
        }
    }

    private static function fromIco(string $bytes): GdImage
    {
        $head = unpack('vreserved/vtype/vcount', $bytes);
        $count = is_array($head) ? self::num($head, 'count') : 0;
        if ($count < 1 || $count > 64) {
            throw new IconProblem('The ICO file holds no usable image.');
        }
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $entry = strlen($bytes) >= 6 + 16 * ($i + 1) ? unpack('Cwidth/Cheight/Ccolors/Creserved/vplanes/vbits/Vsize/Voffset', $bytes, 6 + 16 * $i) : false;
            if (!is_array($entry)) {
                break;
            }
            $size = self::num($entry, 'size');
            $offset = self::num($entry, 'offset');
            if ($size < 8 || $offset + $size > strlen($bytes)) {
                continue;
            }
            $entries[] = [
                'area' => (self::num($entry, 'width') ?: 256) * (self::num($entry, 'height') ?: 256),
                'bits' => self::num($entry, 'bits'),
                'data' => substr($bytes, $offset, $size),
            ];
        }
        usort($entries, static fn(array $a, array $b): int => [$b['area'], $b['bits']] <=> [$a['area'], $a['bits']]);
        $problem = new IconProblem('The ICO file holds no usable image.');
        foreach ($entries as $entry) {
            try {
                return str_starts_with($entry['data'], self::PNG_SIGNATURE) ? self::decode($entry['data']) : self::bitmap($entry['data']);
            } catch (IconProblem $e) {
                $problem = $e;
            }
        }
        throw $problem;
    }

    /** An ICO entry that is a bitmap: a DIB (no file header) with the picture, then a 1-bit mask of transparent pixels. */
    private static function bitmap(string $data): GdImage
    {
        $head = strlen($data) >= 40 ? unpack('VheaderSize/Vwidth/Vheight/vplanes/vbits/Vcompression/VimageSize/VxPpm/VyPpm/VcolorsUsed', $data) : false;
        if (!is_array($head) || self::num($head, 'headerSize') !== 40 || self::num($head, 'compression') !== 0 || !in_array(self::num($head, 'bits'), [1, 4, 8, 24, 32], true)) {
            throw new IconProblem('This ICO entry is a bitmap format the list does not read.');
        }
        $width = self::num($head, 'width');
        $height = intdiv(self::num($head, 'height'), 2);   // the height counts the picture and its mask
        $bits = self::num($head, 'bits');
        self::checkSize($width, $height);

        $palette = [];
        $pixels = 40;
        if ($bits <= 8) {
            $colors = self::num($head, 'colorsUsed') ?: 1 << $bits;
            if ($colors > 1 << $bits || strlen($data) < 40 + 4 * $colors) {
                throw new IconProblem('The ICO entry\'s palette is damaged.');
            }
            for ($i = 0; $i < $colors; $i++) {
                $palette[$i] = [ord($data[40 + 4 * $i + 2]), ord($data[40 + 4 * $i + 1]), ord($data[40 + 4 * $i])];
            }
            $pixels = 40 + 4 * $colors;
        }
        $stride = intdiv($width * $bits + 31, 32) * 4;
        $maskStride = intdiv($width + 31, 32) * 4;
        $maskAt = $pixels + $stride * $height;
        if (strlen($data) < $maskAt) {
            throw new IconProblem('The ICO entry is cut short.');
        }
        $hasMask = strlen($data) >= $maskAt + $maskStride * $height;

        // A 32-bit bitmap carries its own alpha, unless every alpha is 0 (then the mask says what is transparent).
        $ownAlpha = false;
        for ($y = 0; $bits === 32 && !$ownAlpha && $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($data[$pixels + $y * $stride + 4 * $x + 3] !== "\x00") {
                    $ownAlpha = true;
                    break;
                }
            }
        }

        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        if ($image === false) {
            throw new IconProblem('The image could not be decoded.');
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        for ($y = 0; $y < $height; $y++) {
            $row = $height - 1 - $y;   // bitmap rows run bottom to top
            $start = $pixels + $row * $stride;
            for ($x = 0; $x < $width; $x++) {
                $alpha = 255;
                if ($bits === 32) {
                    [$blue, $green, $red, $alpha] = [ord($data[$start + 4 * $x]), ord($data[$start + 4 * $x + 1]), ord($data[$start + 4 * $x + 2]), ord($data[$start + 4 * $x + 3])];
                } elseif ($bits === 24) {
                    [$blue, $green, $red] = [ord($data[$start + 3 * $x]), ord($data[$start + 3 * $x + 1]), ord($data[$start + 3 * $x + 2])];
                } else {
                    $byte = ord($data[$start + intdiv($x * $bits, 8)]);
                    $index = ($byte >> (8 - $bits - ($x * $bits) % 8)) & ((1 << $bits) - 1);
                    [$red, $green, $blue] = $palette[$index] ?? [0, 0, 0];
                }
                if (!($bits === 32 && $ownAlpha) && $hasMask) {
                    $masked = (ord($data[$maskAt + $row * $maskStride + ($x >> 3)]) >> (7 - ($x & 7))) & 1;
                    $alpha = $masked === 1 ? 0 : 255;
                }
                $color = imagecolorallocatealpha($image, $red, $green, $blue, 127 - ($alpha >> 1));
                if ($color !== false) {
                    imagesetpixel($image, $x, $y, $color);
                }
            }
        }
        return $image;
    }

    /** Scales to fit 64x64 (keeping the proportions), centred on a transparent square, and writes a PNG. */
    private static function fit(GdImage $source): string
    {
        if (!imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(self::SIZE / $width, self::SIZE / $height);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        if ($out === false) {
            throw new IconProblem('The image could not be made.');
        }
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $clear = imagecolorallocatealpha($out, 0, 0, 0, 127);
        if ($clear !== false) {
            imagefill($out, 0, 0, $clear);
        }
        imagecopyresampled($out, $source, intdiv(self::SIZE - $newWidth, 2), intdiv(self::SIZE - $newHeight, 2), 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagepng($out, null, 9);
        $png = ob_get_clean();
        if ($png === false || $png === '') {
            throw new IconProblem('The icon could not be written as a PNG.');
        }
        return $png;
    }
}
