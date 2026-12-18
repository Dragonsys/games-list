<?php

declare(strict_types=1);

use GamesList\Icon\IconImage;
use GamesList\Icon\IconProblem;

final class IconImageTest extends TestCase
{
    private function convert(string $bytes): string
    {
        return IconImage::toPng($bytes);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function size(string $png): array
    {
        $info = getimagesizefromstring($png);
        $this->assertTrue($info !== false, 'a picture');
        return [$info[0], $info[1], $info[2]];
    }

    private function refuses(string $bytes, string $fragment, string $what): void
    {
        $this->assertThrows(static fn() => IconImage::toPng($bytes), IconProblem::class, $fragment, $what);
    }

    public function testAPngBecomesA64By64Png(): void
    {
        $png = $this->convert(Images::png(16, 16));
        $this->assertSame([64, 64, IMAGETYPE_PNG], $this->size($png), 'size and type');
        $this->assertSame([200, 30, 30, 255], Images::pixel($png, 32, 32), 'the colour is kept');
    }

    public function testTransparencyIsKept(): void
    {
        $png = $this->convert(Images::png(64, 64, [10, 200, 10], true));
        $this->assertSame(0, Images::pixel($png, 0, 0)[3], 'the clear corner stays clear');
        $this->assertSame(255, Images::pixel($png, 40, 40)[3], 'the rest stays opaque');
    }

    public function testAPictureThatIsNotSquareIsCentredWithTransparentBars(): void
    {
        $wide = $this->convert(Images::png(128, 64));
        $this->assertSame(0, Images::pixel($wide, 32, 2)[3], 'a bar above');
        $this->assertSame(0, Images::pixel($wide, 32, 61)[3], 'a bar below');
        $this->assertSame(255, Images::pixel($wide, 32, 32)[3], 'the picture in the middle');
        $this->assertSame(255, Images::pixel($wide, 2, 32)[3], 'and across the full width');
        $tall = $this->convert(Images::png(32, 128));
        $this->assertSame(0, Images::pixel($tall, 2, 32)[3], 'a bar at the left');
        $this->assertSame(255, Images::pixel($tall, 32, 2)[3], 'and the picture full height');
    }

    public function testJpegGifAndWebpAreRead(): void
    {
        foreach (['jpeg' => Images::jpeg(48, 48), 'gif' => Images::gif(20, 20), 'webp' => Images::webp(30, 30)] as $type => $bytes) {
            $this->assertSame([64, 64, IMAGETYPE_PNG], $this->size($this->convert($bytes)), $type);
        }
    }

    public function testNothingOfTheOriginalIsKept(): void
    {
        $original = Images::png(32, 32);
        $text = 'Hello' . "\x00" . 'World';
        $with = substr($original, 0, 33) . pack('N', strlen($text)) . 'tEXt' . $text . pack('N', crc32('tEXt' . $text)) . substr($original, 33);
        $this->assertTrue(str_contains($with, 'tEXt'), 'the test file has a text chunk');
        $this->assertTrue(!str_contains($this->convert($with), 'tEXt'), 'a text chunk is dropped');
    }

    public function testTheLimitIs1024PixelsAndIsJudgedFromTheHeader(): void
    {
        $this->assertSame([64, 64, IMAGETYPE_PNG], $this->size($this->convert(Images::png(1024, 1024))), 'exactly 1024 is fine');
        $this->refuses(Images::png(1025, 10), '1025x10 pixels', 'too wide');
        $this->refuses(Images::png(10, 1025), '10x1025 pixels', 'too tall');
        // A small file that claims 60000 x 60000 pixels in its header must be refused before anything is decoded.
        $png = Images::png(8, 8);
        $forged = substr($png, 0, 16) . pack('N', 60000) . pack('N', 60000) . substr($png, 24);
        $this->refuses($forged, '60000x60000 pixels', 'a forged header');
    }

    public function testWhatIsNotAnImageIsRefused(): void
    {
        $this->refuses('', 'not an image', 'empty');
        $this->refuses('just some text', 'not an image', 'text');
        $this->refuses('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><circle r="30"/></svg>', '(PNG, JPEG, GIF, WebP', 'svg (PHP 8.5 reads its size, 8.4 does not: refused either way)');
        $this->refuses('<html><body>Not found</body></html>', 'not an image', 'an error page');
        $this->refuses(random_bytes(500), 'not an image', 'random bytes');
        $png = Images::png(32, 32);
        $this->refuses(substr($png, 0, 60), 'could not be decoded', 'a cut-off PNG');
        $this->refuses("GIF89a" . str_repeat("\x00", 4), 'not an image', 'a bare GIF header');
    }

    public function testAnIcoWithPngEntriesUsesTheLargest(): void
    {
        $ico = Images::ico([
            ['width' => 16, 'height' => 16, 'bits' => 32, 'data' => Images::png(16, 16, [255, 0, 0])],
            ['width' => 48, 'height' => 48, 'bits' => 32, 'data' => Images::png(48, 48, [0, 255, 0])],
            ['width' => 32, 'height' => 32, 'bits' => 32, 'data' => Images::png(32, 32, [0, 0, 255])],
        ]);
        $png = $this->convert($ico);
        $this->assertSame([64, 64, IMAGETYPE_PNG], $this->size($png), 'size');
        $this->assertSame([0, 255, 0, 255], Images::pixel($png, 32, 32), 'the 48 pixel entry won');
    }

    public function testAnIcoWithA32BitBitmapKeepsItsAlphaAndItsOrientation(): void
    {
        $dib = Images::dib(16, 16, 32, static fn(int $x, int $y): array => $y < 8 ? [255, 0, 0, 255] : [0, 0, 255, $x < 8 ? 255 : 100]);
        $png = $this->convert(Images::ico([['width' => 16, 'height' => 16, 'bits' => 32, 'data' => $dib]]));
        $this->assertSame([255, 0, 0, 255], Images::pixel($png, 32, 8), 'the top half is red (rows run bottom to top in a bitmap)');
        $this->assertSame([0, 0, 255, 255], Images::pixel($png, 8, 56), 'the bottom left is blue and opaque');
        $partly = Images::pixel($png, 56, 56)[3];
        $this->assertTrue($partly > 60 && $partly < 140, 'the bottom right keeps its own alpha (about 100): ' . $partly);
    }

    public function testAnIcoWith24BitAnd8BitBitmapsUsesTheMask(): void
    {
        $masked = static fn(int $x, int $y): array => $x < 8 ? [10, 200, 10, 255] : [10, 200, 10, 0];
        $png = $this->convert(Images::ico([['width' => 16, 'height' => 16, 'bits' => 24, 'data' => Images::dib(16, 16, 24, $masked)]]));
        $this->assertSame([10, 200, 10, 255], Images::pixel($png, 8, 32), '24 bits: the left half shows');
        $this->assertSame(0, Images::pixel($png, 56, 32)[3], '24 bits: the mask makes the right half clear');

        $palette = [[0, 0, 0], [250, 250, 0], [0, 250, 250]];
        $indexed = static fn(int $x, int $y): array => [$x < 8 ? 1 : 2, 0, 0, 255];
        $png = $this->convert(Images::ico([['width' => 16, 'height' => 16, 'bits' => 8, 'data' => Images::dib(16, 16, 8, $indexed, $palette)]]));
        $this->assertSame([250, 250, 0, 255], Images::pixel($png, 8, 32), '8 bits: palette entry 1');
        $this->assertSame([0, 250, 250, 255], Images::pixel($png, 56, 32), '8 bits: palette entry 2');

        $two = [[0, 0, 0], [255, 255, 255]];
        $oneBit = static fn(int $x, int $y): array => [($x + $y) % 2, 0, 0, 255];
        $png = $this->convert(Images::ico([['width' => 8, 'height' => 8, 'bits' => 1, 'data' => Images::dib(8, 8, 1, $oneBit, $two)]]));
        $this->assertSame(255, Images::pixel($png, 4, 4)[3], '1 bit: decoded');
    }

    public function testAnIcoFallsBackToAnEntryItCanReadAndRefusesWhenNoneIsReadable(): void
    {
        $unreadable = Images::dib(32, 32, 32, static fn(int $x, int $y): array => [1, 2, 3, 255], [], 3);
        $good = Images::png(16, 16, [9, 9, 200]);
        $both = Images::ico([
            ['width' => 32, 'height' => 32, 'bits' => 32, 'data' => $unreadable],
            ['width' => 16, 'height' => 16, 'bits' => 32, 'data' => $good],
        ]);
        $this->assertSame([9, 9, 200, 255], Images::pixel($this->convert($both), 32, 32), 'the larger entry is a bitmap format that is not read, so the smaller PNG is used');
        $this->refuses(Images::ico([['width' => 32, 'height' => 32, 'bits' => 32, 'data' => $unreadable]]), 'bitmap format the list does not read', 'compressed bitmap only');
        $this->refuses("\x00\x00\x01\x00\x00\x00", 'no usable image', 'no entries');
        $this->refuses(substr(Images::ico([['width' => 16, 'height' => 16, 'bits' => 32, 'data' => $good]]), 0, 40), 'no usable image', 'cut short');
        $big = Images::ico([['width' => 0, 'height' => 0, 'bits' => 32, 'data' => Images::png(2000, 8)]]);
        $this->refuses($big, 'pixels', 'an entry over the limit');
    }
}
