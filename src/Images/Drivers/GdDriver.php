<?php
namespace WackyStudio\Flatblog\Images\Drivers;

/**
 * ext-gd. Decodes with imagecreatefromstring() and encodes into an output
 * buffer. GD drops colour profiles, so photos in another colour space than
 * sRGB can shift slightly; Imagick keeps them.
 */
class GdDriver implements ImageDriver
{
    /**
     * @var string|null
     */
    private $version;

    public function name(): string
    {
        return 'gd';
    }

    public function available(): bool
    {
        return extension_loaded('gd');
    }

    public function version(): string
    {
        return $this->version ??= 'gd ' . (gd_info()['GD Version'] ?? '?') . ' php ' . PHP_VERSION;
    }

    public function canDecode(string $format): bool
    {
        if (!$this->available()) {
            return false;
        }

        $type = $this->imageType($format);

        return $type !== 0 && (imagetypes() & $type) !== 0;
    }

    public function canEncode(string $format): bool
    {
        $function = ['jpeg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp', 'avif' => 'imageavif'][$format] ?? null;

        return $function !== null && function_exists($function) && $this->canDecode($format);
    }

    public function encode(string $blob, int $orientation, array $variants, int $quality): array
    {
        return ImageProcessingFailed::guard(function () use ($blob, $orientation, $variants, $quality) {
            $this->ensureMemoryFor($blob);
            $image = imagecreatefromstring($blob);

            if ($image === false) {
                throw new ImageProcessingFailed('GD could not decode the image');
            }

            if (!imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }

            $image = $this->upright($image, $orientation);
            $width = imagesx($image);
            $height = imagesy($image);
            $encoded = [];

            foreach ($variants as $key => $variant) {
                $copy = $image;

                if ($variant['width'] !== null && $variant['width'] < $width) {
                    $copy = imagecreatetruecolor($variant['width'], max(1, (int) round($height * $variant['width'] / $width)));
                    imagealphablending($copy, false);
                    imagesavealpha($copy, true);
                    imagefill($copy, 0, 0, imagecolorallocatealpha($copy, 0, 0, 0, 127));

                    if (!imagecopyresampled($copy, $image, 0, 0, 0, 0, imagesx($copy), imagesy($copy), $width, $height)) {
                        throw new ImageProcessingFailed('GD could not resize the image');
                    }
                }

                $encoded[$key] = $this->write($copy, $variant['format'], $quality);
            }

            return $encoded;
        });
    }

    /**
     * GD allocates pixels inside PHP's memory_limit, and running out is a
     * fatal error no build can recover from. Refuse an image that cannot fit:
     * 4 bytes a pixel, twice (a turned or resized copy beside the original).
     */
    private function ensureMemoryFor(string $blob)
    {
        $limit = $this->bytes((string) ini_get('memory_limit'));
        $size = getimagesizefromstring($blob);

        if ($limit <= 0 || !is_array($size)) {
            return;
        }

        $needed = $size[0] * $size[1] * 4 * 2 + strlen($blob);

        if (memory_get_usage() + $needed > $limit) {
            throw new ImageProcessingFailed(sprintf('%dx%d is too large for memory_limit %s with GD (Imagick is not bound by it)', $size[0], $size[1], ini_get('memory_limit')));
        }
    }

    /**
     * php.ini shorthand (128M, 1G) in bytes; 0 or less is no limit.
     */
    private function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        switch (strtolower(substr($value, -1))) {
            case 'g':
                return $number * 1024 * 1024 * 1024;
            case 'm':
                return $number * 1024 * 1024;
            case 'k':
                return $number * 1024;
        }

        return $number;
    }

    /**
     * @param \GdImage $image
     */
    private function write($image, string $format, int $quality): string
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();

        try {
            switch ($format) {
                case 'jpeg':
                    $written = imagejpeg($image, null, $quality);
                    break;
                case 'png':
                    $written = imagepng($image);
                    break;
                case 'webp':
                    $written = imagewebp($image, null, $quality);
                    break;
                case 'avif':
                    $written = imageavif($image, null, $quality);
                    break;
                default:
                    $written = false;
            }
        } finally {
            $blob = ob_get_clean();
        }

        if ($written === false || $blob === '' || $blob === false) {
            throw new ImageProcessingFailed("GD could not encode {$format}");
        }

        return $blob;
    }

    /**
     * Apply EXIF orientation 2-8, as cameras and phones record it.
     *
     * @param \GdImage $image
     *
     * @return \GdImage
     */
    private function upright($image, int $orientation)
    {
        $transparent = 0;

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $image = imagerotate($image, 180, $transparent);
                break;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 5:
                $image = imagerotate($image, -90, $transparent);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 6:
                $image = imagerotate($image, -90, $transparent);
                break;
            case 7:
                $image = imagerotate($image, 90, $transparent);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 8:
                $image = imagerotate($image, 90, $transparent);
                break;
        }

        if ($image === false) {
            throw new ImageProcessingFailed('GD could not rotate the image');
        }

        return $image;
    }

    private function imageType(string $format): int
    {
        switch ($format) {
            case 'jpeg':
                return IMG_JPG;
            case 'png':
                return IMG_PNG;
            case 'webp':
                return defined('IMG_WEBP') ? IMG_WEBP : 0;
            case 'avif':
                return defined('IMG_AVIF') ? IMG_AVIF : 0;
        }

        return 0;
    }
}
