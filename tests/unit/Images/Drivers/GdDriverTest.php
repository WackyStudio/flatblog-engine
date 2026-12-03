<?php

use WackyStudio\Flatblog\Images\Drivers\GdDriver;
use WackyStudio\Flatblog\Images\Drivers\ImageDriver;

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
}
