<?php
namespace WackyStudio\Flatblog\Tests\Doubles;

use WackyStudio\Flatblog\Images\Drivers\ImageDriver;
use WackyStudio\Flatblog\Images\Drivers\ImageProcessingFailed;

/**
 * An image driver that "encodes" by describing what it was asked for, and
 * counts how often it was asked.
 */
class FakeImageDriver implements ImageDriver
{
    /**
     * @var array[] One entry per encode() call: the requested variants.
     */
    public $calls = [];

    /**
     * @var string[] Formats it can neither read nor write.
     */
    public $unsupported = [];

    /**
     * @var bool Fail every encode().
     */
    public $failing = false;

    public $isAvailable = true;

    public $driverName = 'gd';

    public $driverVersion = 'fake 1';

    public function name(): string
    {
        return $this->driverName;
    }

    public function available(): bool
    {
        return $this->isAvailable;
    }

    public function version(): string
    {
        return $this->driverVersion;
    }

    public function canDecode(string $format): bool
    {
        return !in_array($format, $this->unsupported, true);
    }

    public function canEncode(string $format): bool
    {
        return $this->canDecode($format);
    }

    public function encode(string $blob, int $orientation, array $variants, int $quality): array
    {
        $this->calls[] = $variants;

        if ($this->failing) {
            throw new ImageProcessingFailed('broken image');
        }

        $encoded = [];

        foreach ($variants as $key => $variant) {
            $encoded[$key] = sprintf('%s %s q%d o%d from %s', $variant['format'], $variant['width'] ?? 'full', $quality, $orientation, md5($blob));
        }

        return $encoded;
    }

    /**
     * How many variants were encoded in all.
     */
    public function encoded(): int
    {
        return array_sum(array_map('count', $this->calls));
    }

    /**
     * Just enough of a PNG for getimagesize(): the signature and an IHDR
     * chunk with the size, then $salt so images can differ.
     */
    public static function png(int $width, int $height, string $salt = ''): string
    {
        $ihdr = pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr)) . $salt;
    }
}
