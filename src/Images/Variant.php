<?php
namespace WackyStudio\Flatblog\Images;

/**
 * A resized or converted copy of an image, kept in the variant cache.
 */
final class Variant
{
    /**
     * @param string $path      Relative to build/, e.g. `images/hero-480w.webp`.
     * @param int    $width     In pixels, after EXIF orientation.
     * @param string $format    jpeg, png, webp or avif.
     * @param string $cachePath Where the bytes are, relative to the site root.
     * @param bool   $processed True when this build made it, false for a cache hit.
     */
    public function __construct(
        public readonly string $path,
        public readonly int $width,
        public readonly string $format,
        public readonly string $cachePath,
        public readonly bool $processed
    ) {
    }
}
