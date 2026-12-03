<?php
namespace WackyStudio\Flatblog\Images;

/**
 * The `images:` key of config.yml, normalised (docs/images.md).
 *
 * Without the key the image builder behaves exactly as before Wave 7, so
 * existing sites build byte-identically. Any `images:` key, even an empty one,
 * opts the site in: extensions are matched case-insensitively and `jpeg` and
 * `avif` are copied too.
 */
final class ImageOptions
{
    const FORMATS = ['webp', 'avif'];
    const DRIVERS = ['auto', 'gd', 'imagick'];
    const DEFAULT_QUALITY = 80;

    /**
     * @param int[]    $widths  Ascending, unique, positive.
     * @param string[] $formats A subset of FORMATS, in config order.
     * @param string[] $problems What was ignored in config.yml, for warnings.
     */
    private function __construct(
        public readonly bool $enabled,
        public readonly bool $nested,
        public readonly array $widths,
        public readonly array $formats,
        public readonly int $quality,
        public readonly string $driver,
        public readonly array $problems
    ) {
    }

    public static function disabled(): self
    {
        return new self(false, false, [], [], self::DEFAULT_QUALITY, 'auto', []);
    }

    /**
     * @param array $config The whole parsed config.yml.
     */
    public static function fromConfig(array $config): self
    {
        if (!array_key_exists('images', $config)) {
            return self::disabled();
        }

        // `images:`, `images: true` and `images: {}` all opt in with the defaults.
        $images = is_array($config['images']) ? $config['images'] : [];
        $problems = [];

        if ($config['images'] === false) {
            return self::disabled();
        }

        $nested = $images['nested'] ?? false;
        if (!is_bool($nested)) {
            $problems[] = 'images.nested must be true or false';
            $nested = false;
        }

        $widths = [];
        foreach (self::listOf($images['widths'] ?? []) as $width) {
            if (is_int($width) && $width > 0) {
                $widths[] = $width;
            } else {
                $problems[] = 'images.widths: ' . json_encode($width) . ' is not a positive whole number';
            }
        }
        $widths = array_values(array_unique($widths));
        sort($widths);

        $formats = [];
        foreach (self::listOf($images['formats'] ?? []) as $format) {
            $format = is_string($format) ? strtolower($format) : $format;
            if (in_array($format, self::FORMATS, true)) {
                $formats[] = $format;
            } else {
                $problems[] = 'images.formats: ' . json_encode($format) . ' is not one of ' . implode(', ', self::FORMATS);
            }
        }
        $formats = array_values(array_unique($formats));

        $quality = $images['quality'] ?? self::DEFAULT_QUALITY;
        if (!is_int($quality) || $quality < 1 || $quality > 100) {
            $problems[] = 'images.quality must be a whole number from 1 to 100';
            $quality = self::DEFAULT_QUALITY;
        }

        $driver = $images['driver'] ?? 'auto';
        if (!in_array($driver, self::DRIVERS, true)) {
            $problems[] = 'images.driver must be one of ' . implode(', ', self::DRIVERS);
            $driver = 'auto';
        }

        return new self(true, $nested, $widths, $formats, $quality, $driver, $problems);
    }

    /**
     * True when images are resized or converted, which needs GD or Imagick.
     */
    public function hasVariants(): bool
    {
        return $this->widths !== [] || $this->formats !== [];
    }

    private static function listOf($value): array
    {
        return is_array($value) ? array_values($value) : [$value];
    }
}
