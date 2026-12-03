<?php

use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Images\Drivers\ImageDriver;
use WackyStudio\Flatblog\Images\Drivers\ImageProcessingFailed;

/**
 * What every image driver must do, run against the real extension. Skipped
 * when the extension, or a codec, is missing.
 */
abstract class DriverContractTests extends PHPUnit\Framework\TestCase
{
    abstract protected function driver(): ImageDriver;

    /**
     * A $width x $height PNG, left half red, right half transparent.
     */
    abstract protected function png(int $width, int $height): string;

    /**
     * @return array{int, int, bool} Width, height and whether the top-right pixel is transparent.
     */
    abstract protected function inspect(string $blob): array;

    protected function setUp(): void
    {
        if (!$this->driver()->available()) {
            $this->markTestSkipped('ext-' . $this->driver()->name() . ' is not loaded');
        }
    }

    private function needs(string $format)
    {
        if (!$this->driver()->canEncode($format)) {
            $this->markTestSkipped($this->driver()->name() . ' cannot write ' . $format . ' here');
        }
    }

    #[Test]
    public function it_resizes_keeping_the_aspect_ratio_and_transparency()
    {
        $this->needs('png');

        $out = $this->driver()->encode($this->png(40, 20), 1, ['small' => ['width' => 10, 'format' => 'png']], 80);

        $this->assertSame(['small'], array_keys($out));
        $this->assertSame([10, 5, true], $this->inspect($out['small']));
    }

    #[Test]
    public function it_never_upscales()
    {
        $this->needs('png');

        $out = $this->driver()->encode($this->png(40, 20), 1, ['big' => ['width' => 80, 'format' => 'png']], 80);

        $this->assertSame([40, 20], array_slice($this->inspect($out['big']), 0, 2));
    }

    #[Test]
    public function it_converts_to_webp()
    {
        $this->needs('webp');

        $out = $this->driver()->encode($this->png(40, 20), 1, ['w' => ['width' => 20, 'format' => 'webp'], 'full' => ['width' => null, 'format' => 'webp']], 80);

        $this->assertSame('WEBP', substr($out['w'], 8, 4));
        $this->assertSame([20, 10], array_slice(getimagesizefromstring($out['w']), 0, 2));
        $this->assertSame([40, 20], array_slice(getimagesizefromstring($out['full']), 0, 2));
    }

    #[Test]
    public function it_converts_to_avif()
    {
        $this->needs('avif');

        $out = $this->driver()->encode($this->png(40, 20), 1, ['a' => ['width' => 20, 'format' => 'avif']], 60);

        $this->assertSame('ftypavif', substr($out['a'], 4, 8));
    }

    #[Test]
    public function it_turns_photos_upright()
    {
        $this->needs('png');

        // Orientation 6: stored on its side, shown turned a quarter clockwise.
        $out = $this->driver()->encode($this->png(40, 20), 6, ['up' => ['width' => null, 'format' => 'png']], 80);

        $this->assertSame([20, 40], array_slice($this->inspect($out['up']), 0, 2));
    }

    #[Test]
    public function the_same_input_gives_the_same_bytes()
    {
        $this->needs('webp');
        $png = $this->png(40, 20);
        $variants = ['w' => ['width' => 20, 'format' => 'webp'], 'p' => ['width' => 20, 'format' => 'png']];

        $this->assertSame($this->driver()->encode($png, 1, $variants, 80), $this->driver()->encode($png, 1, $variants, 80));
    }

    #[Test]
    public function a_broken_image_fails_without_printing_a_warning()
    {
        $this->needs('png');

        ob_start();
        try {
            $this->driver()->encode("\x89PNG\r\n\x1a\nbroken", 1, ['x' => ['width' => 10, 'format' => 'png']], 80);
            $this->fail('expected ImageProcessingFailed');
        } catch (ImageProcessingFailed $exception) {
            $this->assertNotSame('', $exception->getMessage());
        } finally {
            $this->assertSame('', ob_get_clean());
        }
    }
}
