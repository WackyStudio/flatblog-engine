<?php
namespace WackyStudio\Flatblog\Images\Drivers;

use Imagick;

/**
 * ext-imagick. Reads with readImageBlob() and writes with getImageBlob().
 * Metadata is stripped except the colour profile.
 */
class ImagickDriver implements ImageDriver
{
    const FORMATS = ['jpeg' => 'JPEG', 'png' => 'PNG', 'webp' => 'WEBP', 'avif' => 'AVIF'];

    /**
     * Asked once per process: what the library can do never changes while it runs.
     *
     * @var string|null
     */
    private $version;
    /**
     * @var array<string, bool> format => supported
     */
    private $supported = [];

    public function name(): string
    {
        return 'imagick';
    }

    public function available(): bool
    {
        return extension_loaded('imagick');
    }

    public function version(): string
    {
        return $this->version ??= 'imagick ' . phpversion('imagick') . ' ' . (Imagick::getVersion()['versionString'] ?? '?');
    }

    public function canDecode(string $format): bool
    {
        return $this->supported[$format] ??= $this->available() && isset(self::FORMATS[$format]) && Imagick::queryFormats(self::FORMATS[$format]) !== [];
    }

    public function canEncode(string $format): bool
    {
        return $this->canDecode($format);
    }

    public function encode(string $blob, int $orientation, array $variants, int $quality): array
    {
        return ImageProcessingFailed::guard(function () use ($blob, $orientation, $variants, $quality) {
            $image = new Imagick();
            $image->readImageBlob($blob);

            if ($image->getNumberImages() > 1) {
                throw new ImageProcessingFailed('animated images are not resized');
            }

            $this->upright($image, $orientation);

            $profiles = $image->getImageProfiles('icc', true);
            $image->stripImage();
            if (isset($profiles['icc'])) {
                $image->profileImage('icc', $profiles['icc']);
            }

            $width = $image->getImageWidth();
            $height = $image->getImageHeight();
            $encoded = [];

            foreach ($variants as $key => $variant) {
                $copy = clone $image;

                if ($variant['width'] !== null && $variant['width'] < $width) {
                    $copy->resizeImage($variant['width'], max(1, (int) round($height * $variant['width'] / $width)), Imagick::FILTER_LANCZOS, 1);
                }

                $copy->setImageFormat(self::FORMATS[$variant['format']]);
                if ($variant['format'] !== 'png') {
                    $copy->setImageCompressionQuality($quality);
                } else {
                    // No timestamps, so the same input always gives the same bytes.
                    $copy->setOption('png:exclude-chunks', 'date,time');
                }

                $encoded[$key] = $copy->getImageBlob();
                $copy->clear();

                if ($encoded[$key] === '') {
                    throw new ImageProcessingFailed("Imagick could not encode {$variant['format']}");
                }
            }

            $image->clear();

            return $encoded;
        });
    }

    /**
     * Apply EXIF orientation 2-8. rotateImage() turns clockwise.
     */
    private function upright(Imagick $image, int $orientation)
    {
        switch ($orientation) {
            case 2:
                $image->flopImage();
                break;
            case 3:
                $image->rotateImage('none', 180);
                break;
            case 4:
                $image->flipImage();
                break;
            case 5:
                $image->rotateImage('none', 90);
                $image->flopImage();
                break;
            case 6:
                $image->rotateImage('none', 90);
                break;
            case 7:
                $image->rotateImage('none', 270);
                $image->flopImage();
                break;
            case 8:
                $image->rotateImage('none', 270);
                break;
        }

        $image->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
    }
}
