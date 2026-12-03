<?php

use WackyStudio\Flatblog\Images\Drivers\GdDriver;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Images\Drivers\ImageDriver;
use WackyStudio\Flatblog\Images\Drivers\ImageProcessingFailed;

require_once __DIR__ . '/DriverContractTests.php';

class GdDriverTest extends DriverContractTests
{
    protected function driver(): ImageDriver
    {
        return new GdDriver();
    }

    protected function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, imagecolorallocatealpha($image, 255, 0, 0, 0));
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    protected function inspect(string $blob): array
    {
        $image = imagecreatefromstring($blob);
        $alpha = (imagecolorat($image, imagesx($image) - 1, 0) >> 24) & 0x7F;

        return [imagesx($image), imagesy($image), $alpha === 127];
    }

    #[Test]
    public function an_image_too_large_for_memory_limit_is_refused_instead_of_a_fatal_error()
    {
        $png = $this->png(3000, 3000);
        $limit = ini_get('memory_limit');
        // PHP checks the limit against the memory it has reserved, so start from that.
        ini_set('memory_limit', (string) (memory_get_usage(true) + 8 * 1024 * 1024));

        try {
            $this->driver()->encode($png, 1, ['x' => ['width' => 100, 'format' => 'png']], 80);
            $this->fail('expected ImageProcessingFailed');
        } catch (ImageProcessingFailed $exception) {
            $this->assertStringContainsString('3000x3000 is too large for memory_limit', $exception->getMessage());
        } finally {
            ini_set('memory_limit', $limit);
        }
    }
}
