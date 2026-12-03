<?php
namespace WackyStudio\Flatblog\Images\Drivers;

/**
 * Resizes and converts images in memory: a blob in, blobs out, so every read
 * and write stays in Flysystem.
 *
 * Formats are `jpeg`, `png`, `webp` and `avif`.
 */
interface ImageDriver
{
    /**
     * `gd` or `imagick`, as `images.driver` names it.
     */
    public function name(): string;

    /**
     * Whether the PHP extension is loaded.
     */
    public function available(): bool;

    /**
     * The extension and library versions. Part of the cache key, so a new
     * encoder never serves output from an old one.
     */
    public function version(): string;

    public function canDecode(string $format): bool;

    public function canEncode(string $format): bool;

    /**
     * Decode $blob once, turn it upright and make every variant from it.
     *
     * @param int   $orientation EXIF orientation, 1 (upright) to 8.
     * @param array<string, array{width: int|null, format: string}> $variants Width null keeps the size.
     *
     * @return array<string, string> The same keys => encoded blobs.
     *
     * @throws ImageProcessingFailed
     */
    public function encode(string $blob, int $orientation, array $variants, int $quality): array;
}
