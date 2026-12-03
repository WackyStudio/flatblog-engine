<?php

use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Images\ImageOptions;

class ImageOptionsTest extends PHPUnit\Framework\TestCase
{
    #[Test]
    public function without_an_images_key_nothing_is_enabled()
    {
        $this->assertFalse(ImageOptions::fromConfig(['site-domain' => 'x'])->enabled);
        $this->assertFalse(ImageOptions::fromConfig(['images' => false])->enabled);
    }

    #[Test]
    public function an_empty_images_key_opts_in_with_defaults()
    {
        foreach ([null, true, []] as $value) {
            $options = ImageOptions::fromConfig(['images' => $value]);

            $this->assertTrue($options->enabled);
            $this->assertFalse($options->nested);
            $this->assertFalse($options->hasVariants());
            $this->assertSame(80, $options->quality);
            $this->assertSame('auto', $options->driver);
            $this->assertSame([], $options->problems);
        }
    }

    #[Test]
    public function values_are_normalised()
    {
        $options = ImageOptions::fromConfig(['images' => [
            'nested' => true,
            'widths' => [960, 480, 960],
            'formats' => ['WebP', 'avif', 'webp'],
            'quality' => 70,
            'driver' => 'imagick',
        ]]);

        $this->assertTrue($options->nested);
        $this->assertSame([480, 960], $options->widths);
        $this->assertSame(['webp', 'avif'], $options->formats);
        $this->assertSame(70, $options->quality);
        $this->assertSame('imagick', $options->driver);
        $this->assertTrue($options->hasVariants());

        $this->assertSame([800], ImageOptions::fromConfig(['images' => ['widths' => 800]])->widths, 'A single width needs no list');
    }

    #[Test]
    public function invalid_values_fall_back_to_defaults_and_are_reported()
    {
        $options = ImageOptions::fromConfig(['images' => [
            'nested' => 'yes',
            'widths' => [480, -1, 'big'],
            'formats' => ['webp', 'gif'],
            'quality' => 101,
            'driver' => 'vips',
        ]]);

        $this->assertFalse($options->nested);
        $this->assertSame([480], $options->widths);
        $this->assertSame(['webp'], $options->formats);
        $this->assertSame(80, $options->quality);
        $this->assertSame('auto', $options->driver);
        $this->assertSame([
            'images.nested must be true or false',
            'images.widths: -1 is not a positive whole number',
            'images.widths: "big" is not a positive whole number',
            'images.formats: "gif" is not one of webp, avif',
            'images.quality must be a whole number from 1 to 100',
            'images.driver must be one of auto, gd, imagick',
        ], $options->problems);
    }
}
