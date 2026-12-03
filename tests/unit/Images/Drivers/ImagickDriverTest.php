<?php

use WackyStudio\Flatblog\Images\Drivers\ImageDriver;
use WackyStudio\Flatblog\Images\Drivers\ImagickDriver;

require_once __DIR__ . '/DriverContractTests.php';

class ImagickDriverTest extends DriverContractTests
{
    protected function driver(): ImageDriver
    {
        return new ImagickDriver();
    }

    protected function png(int $width, int $height): string
    {
        $image = new Imagick();
        $image->newImage($width, $height, new ImagickPixel('transparent'));
        $draw = new ImagickDraw();
        $draw->setFillColor(new ImagickPixel('red'));
        $draw->rectangle(0, 0, intdiv($width, 2) - 1, $height - 1);
        $image->drawImage($draw);
        $image->setImageFormat('PNG');

        return $image->getImageBlob();
    }

    protected function inspect(string $blob): array
    {
        $image = new Imagick();
        $image->readImageBlob($blob);
        $alpha = $image->getImagePixelColor($image->getImageWidth() - 1, 0)->getColorValue(Imagick::COLOR_ALPHA);

        return [$image->getImageWidth(), $image->getImageHeight(), $alpha < 0.01];
    }
}
