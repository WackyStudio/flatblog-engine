<?php

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\File;
use WackyStudio\Flatblog\Filesystem\Listing;
use WackyStudio\Flatblog\Images\ImageCatalog;
use WackyStudio\Flatblog\Images\ImageOptions;
use WackyStudio\Flatblog\Images\Variant;
use WackyStudio\Flatblog\Images\VariantCache;
use WackyStudio\Flatblog\Tests\Doubles\FakeImageDriver;

class ImageCatalogTest extends PHPUnit\Framework\TestCase
{
    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var FakeImageDriver
     */
    private $driver;
    /**
     * @var BuildDiagnostics
     */
    private $diagnostics;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $this->driver = new FakeImageDriver();
        $this->diagnostics = new BuildDiagnostics('/site', '/site/temp');

        $files = [
            'posts/News/launch/images/hero.jpg' => FakeImageDriver::png(1600, 900),
            'posts/News/launch/images/Logo.PNG' => FakeImageDriver::png(300, 100),
            'posts/News/launch/images/photo.jpeg' => FakeImageDriver::png(800, 600),
            'posts/News/launch/images/icon.svg' => '<svg/>',
            'posts/News/launch/images/notes.txt' => 'not an image',
            'pages/about us/images/hero.jpg' => FakeImageDriver::png(1200, 800, 'other'),
            'pages/about us/images/new.avif' => FakeImageDriver::png(640, 480),
        ];

        foreach ($files as $path => $contents) {
            $this->filesystem->write($path, $contents);
        }
    }

    private function catalog(array $images, ?FakeImageDriver $driver = null): ImageCatalog
    {
        $options = ImageOptions::fromConfig(['images' => $images]);

        return new ImageCatalog(function () {
            return array_merge(
                Listing::contents($this->filesystem, 'posts/News/launch/images'),
                Listing::contents($this->filesystem, 'pages/about us/images')
            );
        }, $options, $options->hasVariants() ? ($driver ?? $this->driver) : null, new VariantCache($this->filesystem), $this->filesystem, $this->diagnostics);
    }

    private function messages(): array
    {
        return array_column($this->diagnostics->entries(), 'message');
    }

    #[Test]
    public function extensions_are_matched_case_insensitively_and_include_jpeg_and_avif()
    {
        $this->assertSame([
            'images/hero.jpg' => 'posts/News/launch/images/hero.jpg',
            'images/icon.svg' => 'posts/News/launch/images/icon.svg',
            'images/Logo.PNG' => 'posts/News/launch/images/Logo.PNG',
            'images/photo.jpeg' => 'posts/News/launch/images/photo.jpeg',
            'images/new.avif' => 'pages/about us/images/new.avif',
        ], $this->catalog([])->originals());
    }

    #[Test]
    public function flat_paths_drop_later_duplicates_and_report_them()
    {
        $catalog = $this->catalog([]);

        $this->assertSame([['pages/about us/images/hero.jpg', 'posts/News/launch/images/hero.jpg', 'images/hero.jpg']], $catalog->dropped());
    }

    #[Test]
    public function nested_paths_keep_every_image_under_its_entity_folder()
    {
        $catalog = $this->catalog(['nested' => true]);

        $this->assertSame([
            'images/posts/News/launch/hero.jpg' => 'posts/News/launch/images/hero.jpg',
            'images/posts/News/launch/icon.svg' => 'posts/News/launch/images/icon.svg',
            'images/posts/News/launch/Logo.PNG' => 'posts/News/launch/images/Logo.PNG',
            'images/posts/News/launch/photo.jpeg' => 'posts/News/launch/images/photo.jpeg',
            'images/pages/about us/hero.jpg' => 'pages/about us/images/hero.jpg',
            'images/pages/about us/new.avif' => 'pages/about us/images/new.avif',
        ], $catalog->originals());
        $this->assertSame([], $catalog->dropped());
    }

    #[Test]
    public function variants_are_never_wider_than_the_image_and_come_narrowest_first()
    {
        $catalog = $this->catalog(['widths' => [480, 960, 2000], 'formats' => ['webp']]);

        $variants = array_map(function (Variant $variant) {
            return [$variant->path, $variant->width, $variant->format];
        }, $catalog->variants('images/hero.jpg'));

        $this->assertSame([
            ['images/hero-480w.jpg', 480, 'jpeg'],
            ['images/hero-480w.jpg.webp', 480, 'webp'],
            ['images/hero-960w.jpg', 960, 'jpeg'],
            ['images/hero-960w.jpg.webp', 960, 'webp'],
            ['images/hero.jpg.webp', 1600, 'webp'],
        ], $variants);

        // One decode for all of them, resized ones with a width, the full-size one without.
        $this->assertCount(1, $this->driver->calls);
        $this->assertSame([480, 480, 960, 960, null], array_column($this->driver->calls[0], 'width'));
    }

    #[Test]
    public function variants_keep_the_original_extension_in_their_own_format()
    {
        $catalog = $this->catalog(['widths' => [100]]);

        $this->assertSame(['images/Logo-100w.PNG'], array_map(function (Variant $variant) {
            return $variant->path;
        }, $catalog->variants('images/Logo.PNG')));
        $this->assertSame([], $catalog->variants('images/icon.svg'), 'SVG is only copied');
    }

    #[Test]
    public function variants_are_cached_by_content_and_options()
    {
        $first = $this->catalog(['widths' => [480], 'formats' => ['webp']]);
        $variants = $first->variants('images/hero.jpg');
        $this->assertTrue($variants[0]->processed);
        $this->assertStringStartsWith('temp/images/', $variants[0]->cachePath);
        $this->assertSame('jpeg 480 q80 o1 from ' . md5($this->filesystem->read('posts/News/launch/images/hero.jpg')), $this->filesystem->read($variants[0]->cachePath));

        // The next build: found, not made.
        $this->driver->calls = [];
        $again = $this->catalog(['widths' => [480], 'formats' => ['webp']])->variants('images/hero.jpg');
        $this->assertSame([], $this->driver->calls);
        $this->assertFalse($again[0]->processed);
        $this->assertSame($variants[0]->cachePath, $again[0]->cachePath);

        // Another quality, another encoder version or other content: made again.
        $this->catalog(['widths' => [480], 'formats' => ['webp'], 'quality' => 60])->variants('images/hero.jpg');
        $this->assertCount(1, $this->driver->calls);

        $this->driver->driverVersion = 'fake 2';
        $this->catalog(['widths' => [480], 'formats' => ['webp']])->variants('images/hero.jpg');
        $this->assertCount(2, $this->driver->calls);

        $this->driver->driverVersion = 'fake 1';
        $this->filesystem->write('posts/News/launch/images/hero.jpg', FakeImageDriver::png(1600, 900, 'edited'));
        $this->catalog(['widths' => [480], 'formats' => ['webp']])->variants('images/hero.jpg');
        $this->assertCount(3, $this->driver->calls);
    }

    #[Test]
    public function finish_prunes_cache_entries_the_build_no_longer_uses()
    {
        $catalog = $this->catalog(['widths' => [480]]);
        $old = $catalog->variants('images/hero.jpg')[0]->cachePath;
        $catalog->finish();

        $catalog = $this->catalog(['widths' => [960]]);
        $new = $catalog->variants('images/hero.jpg')[0]->cachePath;
        $catalog->finish();

        $this->assertFalse($this->filesystem->fileExists($old));
        $this->assertTrue($this->filesystem->fileExists($new));
    }

    #[Test]
    public function srcset_lists_variants_of_one_format_with_their_widths()
    {
        $catalog = $this->catalog(['widths' => [480, 960], 'formats' => ['webp'], 'nested' => true]);

        $this->assertSame(
            '/images/posts/News/launch/hero-480w.jpg 480w, /images/posts/News/launch/hero-960w.jpg 960w, /images/posts/News/launch/hero.jpg 1600w',
            $catalog->srcset('/images/posts/News/launch/hero.jpg')
        );
        $this->assertSame(
            '/images/pages/about%20us/hero-480w.jpg.webp 480w, /images/pages/about%20us/hero-960w.jpg.webp 960w, /images/pages/about%20us/hero.jpg.webp 1200w',
            $catalog->srcset('images/pages/about us/hero.jpg', 'webp'),
            'Paths are URL-encoded, so a space never splits a candidate'
        );
        $this->assertSame(
            '/images/posts/News/launch/hero-480w.jpg 480w, /images/posts/News/launch/hero-960w.jpg 960w, /images/posts/News/launch/hero.jpg 1600w',
            $catalog->srcset(new File('posts/News/launch/images/hero.jpg', 0, 0, '', 'hero.jpg', 'jpg', 'hero')),
            'A file: reference works too'
        );
        $this->assertSame('', $catalog->srcset('/images/posts/News/launch/hero.jpg', 'avif'), 'No avif variants were configured');
        $this->assertSame('/images/posts/News/launch/icon.svg', $catalog->srcset('/images/posts/News/launch/icon.svg'));
        $this->assertSame([], $this->messages());

        $this->assertSame('/images/missing.jpg', $catalog->srcset('/images/missing.jpg'));
        $this->assertSame(['srcset(): no image /images/missing.jpg in this build'], $this->messages());
    }

    #[Test]
    public function a_failing_image_is_copied_without_variants_and_reported()
    {
        $this->driver->failing = true;
        $catalog = $this->catalog(['widths' => [480]]);

        $this->assertSame([], $catalog->variants('images/hero.jpg'));
        $this->assertSame('/images/hero.jpg', $catalog->srcset('/images/hero.jpg'));
        $this->assertSame(['could not process the image, so it is copied without variants: broken image'], $this->messages());
        $this->assertTrue($this->diagnostics->entries()[0]['site']);
    }

    #[Test]
    public function an_image_whose_size_cannot_be_read_gets_no_variants()
    {
        $this->filesystem->write('posts/News/launch/images/hero.jpg', 'not really a jpeg');
        $catalog = $this->catalog(['widths' => [480]]);

        $this->assertSame([], $catalog->variants('images/hero.jpg'));
        $this->assertStringStartsWith('could not read the image size', $this->messages()[0]);
        $this->assertSame([], $this->driver->calls);
    }

    #[Test]
    public function formats_the_driver_cannot_write_are_skipped_with_an_engine_warning()
    {
        $this->driver->unsupported = ['avif'];
        $catalog = $this->catalog(['formats' => ['avif', 'webp']]);

        $this->assertSame(['images/hero.jpg.webp'], array_map(function (Variant $variant) {
            return $variant->path;
        }, $catalog->variants('images/hero.jpg')));
        $this->assertSame([], $catalog->variants('images/new.avif'), 'Nor can it read them');

        $entries = $this->diagnostics->entries();
        $this->assertSame(['gd cannot write avif: no avif variants are made', 'gd cannot read avif: avif images are copied without variants'], array_column($entries, 'message'));
        $this->assertSame([false, false], array_column($entries, 'site'), '--strict does not fail on a missing codec');
    }

    #[Test]
    public function an_image_and_its_hand_made_webp_copy_never_claim_the_same_variant()
    {
        $this->filesystem->write('posts/News/launch/images/hero.webp', FakeImageDriver::png(1600, 900, 'webp copy'));
        $catalog = $this->catalog(['widths' => [480], 'formats' => ['webp']]);

        $paths = function (array $variants) {
            return array_map(function (Variant $variant) {
                return $variant->path;
            }, $variants);
        };

        $this->assertSame(['images/hero-480w.jpg', 'images/hero-480w.jpg.webp', 'images/hero.jpg.webp'], $paths($catalog->variants('images/hero.jpg')));
        $this->assertSame(['images/hero-480w.webp'], $paths($catalog->variants('images/hero.webp')));
        $this->assertSame([], $this->messages());
    }

    #[Test]
    public function without_ext_exif_jpegs_with_exif_data_get_no_variants()
    {
        $options = ImageOptions::fromConfig(['images' => ['widths' => [200]]]);
        $this->filesystem->write('posts/News/launch/images/photo.jpeg', self::jpegWithOrientation(400, 300, 6));
        $this->filesystem->write('posts/News/launch/images/hero.jpg', str_replace('Exif', 'Nope', self::jpegWithOrientation(400, 300, 6)));
        $catalog = new ImageCatalog(function () {
            return Listing::contents($this->filesystem, 'posts/News/launch/images');
        }, $options, $this->driver, new VariantCache($this->filesystem), $this->filesystem, $this->diagnostics, null);

        $this->assertSame([], $catalog->variants('images/photo.jpeg'), 'It could be turned');
        $this->assertCount(1, $catalog->variants('images/hero.jpg'), 'No EXIF data, nothing to turn');
        $this->assertSame([['PHP has no exif extension: JPEG photos with EXIF data are copied without variants, which could come out turned', false]], array_map(function ($entry) {
            return [$entry['message'], $entry['site']];
        }, $this->diagnostics->entries()));
    }

    #[Test]
    public function a_variant_never_replaces_an_image_with_its_name()
    {
        $this->filesystem->write('posts/News/launch/images/hero-480w.jpg', FakeImageDriver::png(480, 270));
        $catalog = $this->catalog(['widths' => [480]]);
        $catalog->originals();

        $this->assertSame([], $catalog->variants('images/hero.jpg'));
        $this->assertSame(['variant images/hero-480w.jpg is not made: that path is already taken'], $this->messages());
    }

    #[Test]
    public function jpeg_orientation_swaps_width_and_height()
    {
        if (!function_exists('exif_read_data')) {
            $this->markTestSkipped('needs ext-exif');
        }

        $this->filesystem->write('posts/News/launch/images/photo.jpeg', self::jpegWithOrientation(400, 300, 6));
        $catalog = $this->catalog(['widths' => [200, 350]]);

        $variants = $catalog->variants('images/photo.jpeg');
        $this->assertSame([200], array_map(function (Variant $variant) {
            return $variant->width;
        }, $variants), '300 wide once turned upright, so 350 would be an upscale');
        $this->assertSame(6, (int) substr($this->filesystem->read($variants[0]->cachePath), strpos($this->filesystem->read($variants[0]->cachePath), ' o') + 2, 1));
    }

    /**
     * A JPEG skeleton with SOF0 (the size), SOS and an EXIF APP1 segment holding only
     * the orientation tag. Enough for getimagesize() and exif_read_data().
     */
    public static function jpegWithOrientation(int $width, int $height, int $orientation): string
    {
        $tiff = 'MM' . pack('n', 42) . pack('N', 8)
            . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('nn', $orientation, 0) . pack('N', 0);
        $app1 = "Exif\0\0" . $tiff;
        $sof = pack('CnnC', 8, $height, $width, 3) . "\x01\x11\x00\x02\x11\x01\x03\x11\x01";

        return "\xFF\xD8"
            . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1
            . "\xFF\xC0" . pack('n', strlen($sof) + 2) . $sof
            . "\xFF\xDA" . pack('n', 12) . "\x03\x01\x00\x02\x11\x03\x11\x00\x3F\x00" . "\x00\x00"
            . "\xFF\xD9";
    }
}
