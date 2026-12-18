<?php

declare(strict_types=1);

/** Small pictures for the icon tests, made with GD (and by hand for ICO, which GD cannot write). */
final class Images
{
    /**
     * A PNG filled with one colour; the corner pixel (0, 0) is fully transparent when asked.
     *
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    public static function png(int $width, int $height, array $rgb = [200, 30, 30], bool $clearCorner = false): string
    {
        return self::encode(self::canvas($width, $height, $rgb, $clearCorner), 'png');
    }

    /** @param array{0: int, 1: int, 2: int} $rgb */
    public static function jpeg(int $width, int $height, array $rgb = [30, 30, 200]): string
    {
        return self::encode(self::canvas($width, $height, $rgb, false), 'jpeg');
    }

    /** @param array{0: int, 1: int, 2: int} $rgb */
    public static function gif(int $width, int $height, array $rgb = [30, 200, 30]): string
    {
        return self::encode(self::canvas($width, $height, $rgb, false), 'gif');
    }

    /** @param array{0: int, 1: int, 2: int} $rgb */
    public static function webp(int $width, int $height, array $rgb = [200, 200, 30]): string
    {
        return self::encode(self::canvas($width, $height, $rgb, false), 'webp');
    }

    /**
     * An ICO file from entries, each with its data already encoded (a PNG, or a bitmap from `dib`).
     *
     * @param list<array{width: int, height: int, bits: int, data: string}> $entries
     */
    public static function ico(array $entries): string
    {
        $head = pack('vvv', 0, 1, count($entries));
        $directory = '';
        $data = '';
        $offset = 6 + 16 * count($entries);
        foreach ($entries as $entry) {
            $directory .= pack('CCCCvvVV', $entry['width'] % 256, $entry['height'] % 256, 0, 0, 1, $entry['bits'], strlen($entry['data']), $offset + strlen($data));
            $data .= $entry['data'];
        }
        return $head . $directory . $data;
    }

    /**
     * A bitmap as an ICO holds it: a 40-byte header (the height counts the mask too), the palette for 8 bits or fewer,
     * the rows bottom to top, then the 1-bit mask (1 means transparent).
     *
     * @param callable(int, int): array{0: int, 1: int, 2: int, 3: int} $pixel (x, y from the top) => [red, green, blue, alpha], or [index, 0, 0, alpha] with a palette
     * @param list<array{0: int, 1: int, 2: int}> $palette
     */
    public static function dib(int $width, int $height, int $bits, callable $pixel, array $palette = [], int $compression = 0): string
    {
        $data = pack('VVVvvVVVVVV', 40, $width, $height * 2, 1, $bits, $compression, 0, 0, 0, count($palette), 0);
        foreach ($palette as [$red, $green, $blue]) {
            $data .= self::byte($blue) . self::byte($green) . self::byte($red) . "\x00";
        }
        $stride = intdiv($width * $bits + 31, 32) * 4;
        $maskStride = intdiv($width + 31, 32) * 4;
        $rows = '';
        $mask = '';
        for ($y = $height - 1; $y >= 0; $y--) {
            $row = str_repeat("\x00", $stride);
            $maskRow = str_repeat("\x00", $maskStride);
            for ($x = 0; $x < $width; $x++) {
                [$a, $b, $c, $alpha] = $pixel($x, $y);
                if ($bits === 32) {
                    $row = substr_replace($row, self::byte($c) . self::byte($b) . self::byte($a) . self::byte($alpha), 4 * $x, 4);
                } elseif ($bits === 24) {
                    $row = substr_replace($row, self::byte($c) . self::byte($b) . self::byte($a), 3 * $x, 3);
                } else {
                    $byte = intdiv($x * $bits, 8);
                    $shift = 8 - $bits - ($x * $bits) % 8;
                    $row[$byte] = self::byte(ord($row[$byte]) | ($a << $shift));
                }
                if ($alpha < 128 && $bits !== 32) {
                    $maskRow[$x >> 3] = self::byte(ord($maskRow[$x >> 3]) | (0x80 >> ($x & 7)));
                }
            }
            $rows .= $row;
            $mask .= $maskRow;
        }
        return $data . $rows . $mask;
    }

    /**
     * The colour of one pixel of a PNG: red, green, blue and alpha (0 transparent, 255 opaque).
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public static function pixel(string $png, int $x, int $y): array
    {
        $image = imagecreatefromstring($png);
        if ($image === false) {
            throw new RuntimeException('not an image');
        }
        $color = imagecolorat($image, $x, $y);
        return [($color >> 16) & 255, ($color >> 8) & 255, $color & 255, 255 - (int) round((($color >> 24) & 127) * 255 / 127)];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private static function canvas(int $width, int $height, array $rgb, bool $clearCorner): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        if ($image === false) {
            throw new RuntimeException('GD cannot make an image');
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, $rgb[0] & 255, $rgb[1] & 255, $rgb[2] & 255, 0));
        if ($clearCorner) {
            imagesetpixel($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        }
        return $image;
    }

    private static function byte(int $value): string
    {
        return chr($value & 255);
    }

    private static function encode(GdImage $image, string $type): string
    {
        ob_start();
        match ($type) {
            'png' => imagepng($image),
            'jpeg' => imagejpeg($image, null, 95),
            'gif' => imagegif($image),
            default => imagewebp($image, null, 90),
        };
        $bytes = ob_get_clean();
        return $bytes === false ? '' : $bytes;
    }
}
