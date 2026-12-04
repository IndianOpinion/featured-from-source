<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromSource\Tests\Unit;

use IndianOpinion\FeaturedFromSource\ImageProbe;
use IndianOpinion\FeaturedFromSource\UnsupportedImageException;
use PHPUnit\Framework\TestCase;

/**
 * Case 51 for AVIF with real files: the Imagick path that PHP 8.1 takes,
 * run directly so it is covered on every PHP version, and the path the
 * running PHP takes through ImageProbe::dimensions().
 */
final class AvifProbeTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/';

    public static function imagickReadsAvif(): bool
    {
        return class_exists('Imagick') && \Imagick::queryFormats('AVIF') !== [];
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: int}>
     */
    public static function avifFiles(): array
    {
        return [
            'landscape' => ['1200x675.avif', 1200, 675],
            'banner' => ['1200x152.avif', 1200, 152],
        ];
    }

    /**
     * @dataProvider avifFiles
     */
    public function testImagickReadsRealAvifDimensions(string $file, int $width, int $height): void
    {
        if (!self::imagickReadsAvif()) {
            self::markTestSkipped('Imagick with an AVIF coder is not available.');
        }
        self::assertSame([$width, $height], ImageProbe::avifDimensionsWithImagick(self::FIXTURES . $file));
    }

    public function testImagickReportsATruncatedAvifAsUnreadable(): void
    {
        if (!self::imagickReadsAvif()) {
            self::markTestSkipped('Imagick with an AVIF coder is not available.');
        }
        $bytes = (string) file_get_contents(self::FIXTURES . '1200x675.avif');
        $file = (string) tempnam(sys_get_temp_dir(), 'ffs');
        try {
            file_put_contents($file, substr($bytes, 0, 40));
            self::assertNull(ImageProbe::avifDimensionsWithImagick($file));
        } finally {
            unlink($file);
        }
    }

    public function testImagickWithoutAvifSupportIsUnsupportedNotUnreadable(): void
    {
        if (self::imagickReadsAvif()) {
            self::markTestSkipped('Imagick here has an AVIF coder.');
        }
        $this->expectException(UnsupportedImageException::class);
        ImageProbe::avifDimensionsWithImagick(self::FIXTURES . '1200x675.avif');
    }

    /**
     * @dataProvider avifFiles
     */
    public function testDimensionsOnThisPhp(string $file, int $width, int $height): void
    {
        if (PHP_VERSION_ID < 80200 && !self::imagickReadsAvif()) {
            $this->expectException(UnsupportedImageException::class);
        }
        self::assertSame([$width, $height], ImageProbe::dimensions(self::FIXTURES . $file, 'avif'));
    }
}
