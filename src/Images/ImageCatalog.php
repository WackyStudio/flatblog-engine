<?php
namespace WackyStudio\Flatblog\Images;

use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\File;
use WackyStudio\Flatblog\Images\Drivers\ImageDriver;
use WackyStudio\Flatblog\Images\Drivers\ImageProcessingFailed;

/**
 * The images of one build when config.yml has an `images:` key: which source
 * goes where in build/, and its variants.
 *
 * Belongs to one build (one Site), so nothing in it goes stale in watch mode.
 * The images/ listing is read on first use, and each image's variants are made
 * (or found in the cache) on first use, by a template's srcset() or by the
 * image builder, whichever comes first.
 */
class ImageCatalog
{
    /**
     * Bumped when the processing itself changes, so old cache entries are not used.
     */
    const PIPELINE_VERSION = 1;

    /**
     * Copied to build/. Matched case-insensitively.
     */
    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'svg', 'webp', 'avif'];

    /**
     * Extension => format of the images that get variants. GIF (often
     * animated), BMP and SVG are only copied.
     */
    const RASTER = ['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp', 'avif' => 'avif'];

    /**
     * @var callable Returns Site::images().
     */
    private $listing;
    /**
     * @var ImageOptions
     */
    private $options;
    /**
     * @var ImageDriver|null Null when no variants are made.
     */
    private $driver;
    /**
     * @var VariantCache
     */
    private $cache;
    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var BuildDiagnostics|null
     */
    private $diagnostics;

    /**
     * @var array<string, string>|null Destination => source path.
     */
    private $originals;
    /**
     * @var array[] Each [dropped source, winning source, destination].
     */
    private $dropped = [];
    /**
     * @var array<string, array{variants: Variant[], width: int|null}> Destination => what was made.
     */
    private $made = [];
    /**
     * @var string[] Variant paths in build/ claimed so far, to keep them from colliding.
     */
    private $claimed = [];
    /**
     * @var string[] Cache paths used by this build.
     */
    private $used = [];
    /**
     * @var callable|null exif_read_data(), or null when ext-exif is missing.
     */
    private $readExif;

    /**
     * @param callable|false|null $readExif exif_read_data() or a stand-in; null when
     *                                      unavailable; false to detect ext-exif.
     */
    public function __construct(callable $listing, ImageOptions $options, ?ImageDriver $driver, VariantCache $cache, Filesystem $filesystem, ?BuildDiagnostics $diagnostics = null, callable|false|null $readExif = false)
    {
        $this->readExif = $readExif === false ? (function_exists('exif_read_data') ? 'exif_read_data' : null) : $readExif;
        $this->listing = $listing;
        $this->options = $options;
        $this->driver = $driver;
        $this->cache = $cache;
        $this->filesystem = $filesystem;
        $this->diagnostics = $diagnostics;
    }

    /**
     * Images copied unchanged, in listing order.
     *
     * Flat (the default): `images/<name>`, and of two images with the same
     * name the first in listing order wins, as before. Nested
     * (`images.nested: true`): `images/<entity folder>/<name>`, so every
     * image is kept.
     *
     * @return array<string, string> Path in build/ => source path.
     */
    public function originals(): array
    {
        if ($this->originals === null) {
            $this->originals = [];

            foreach (($this->listing)() as $file) {
                if ($file['type'] === 'dir' || !in_array(strtolower((string) $file['extension']), self::EXTENSIONS, true)) {
                    continue;
                }

                // Nested: the entity folder without its images/ segment.
                $destination = $this->options->nested
                    ? 'images/' . preg_replace('#/images$#', '', $file['dirname']) . '/' . $file['basename']
                    : 'images/' . $file['basename'];

                if (isset($this->originals[$destination])) {
                    $this->dropped[] = [$file['path'], $this->originals[$destination], $destination];

                    continue;
                }

                $this->originals[$destination] = $file['path'];
            }
        }

        return $this->originals;
    }

    /**
     * Images not copied because an earlier one has the same path in build/.
     *
     * @return array[] Each [dropped source, winning source, destination].
     */
    public function dropped(): array
    {
        $this->originals();

        return $this->dropped;
    }

    /**
     * The variants of the image at $destination, made now or found in the cache.
     *
     * @return Variant[] Narrowest first; empty when the image gets none.
     */
    public function variants(string $destination): array
    {
        return $this->make($destination)['variants'];
    }

    /**
     * A `srcset` value for an image: its variants in one format with their
     * widths, plus the original when it is that format.
     *
     * @param string|File $image  `/images/hero.jpg` (as in build/), or a `file:` reference.
     * @param string|null $format webp or avif; null for the image's own format.
     *
     * @return string `/images/hero-480w.jpg 480w, /images/hero.jpg 1600w`. Paths
     *                are URL-encoded. An image without variants gives its URL
     *                alone; a format it has no variants in gives ''.
     */
    public function srcset($image, ?string $format = null): string
    {
        $destination = $this->destinationOf($image);

        if ($destination === null) {
            $this->warn('srcset(): no image ' . $this->describe($image) . ' in this build', $this->describe($image), true);

            return $format === null && is_string($image) ? $image : '';
        }

        $made = $this->make($destination);
        $own = self::RASTER[strtolower(pathinfo($destination, PATHINFO_EXTENSION))] ?? null;
        $wanted = $format === null ? $own : strtolower($format);

        if ($wanted === null) {
            return $this->url($destination);
        }

        $candidates = [];

        foreach ($made['variants'] as $variant) {
            if ($variant->format === $wanted) {
                $candidates[] = $this->url($variant->path) . ' ' . $variant->width . 'w';
            }
        }

        if ($wanted === $own) {
            if ($made['width'] === null) {
                return $this->url($destination);
            }

            $candidates[] = $this->url($destination) . ' ' . $made['width'] . 'w';
        }

        return implode(', ', $candidates);
    }

    /**
     * Prune the variant cache to what this build used. Call once, after
     * every image is staged.
     */
    public function finish()
    {
        if ($this->options->hasVariants()) {
            $this->cache->prune($this->used);
        }
    }

    /**
     * @return array{variants: Variant[], width: int|null}
     */
    private function make(string $destination): array
    {
        if (isset($this->made[$destination])) {
            return $this->made[$destination];
        }

        $source = $this->originals()[$destination] ?? null;
        $format = self::RASTER[strtolower(pathinfo($destination, PATHINFO_EXTENSION))] ?? null;
        $this->made[$destination] = ['variants' => [], 'width' => null];

        if ($source === null || $format === null || $this->driver === null || !$this->options->hasVariants()) {
            return $this->made[$destination];
        }

        if (!$this->driver->canDecode($format)) {
            $this->warn("{$this->driver->name()} cannot read {$format}: {$format} images are copied without variants", 'config.yml', false);

            return $this->made[$destination];
        }

        $blob = $this->filesystem->read($source);

        try {
            [$width, , $orientation] = ImageProcessingFailed::guard(function () use ($blob, $format) {
                return $this->measure($blob, $format);
            });
        } catch (ImageProcessingFailed $exception) {
            $this->warn('could not read the image size, so it is copied without variants: ' . $exception->getMessage(), $source, true);

            return $this->made[$destination];
        }

        if ($orientation === null) {
            $this->warn('PHP has no exif extension: JPEG photos with EXIF data are copied without variants, which could come out turned', 'config.yml', false);

            return $this->made[$destination];
        }

        $this->made[$destination]['width'] = $width;
        $requests = $this->requests($destination, $format, $width);
        $sourceHash = hash('xxh128', $blob);
        $variants = [];
        $missing = [];

        foreach ($requests as $index => $request) {
            $cachePath = $this->cache->path($this->cacheKey($sourceHash, $orientation, $request), $request['extension']);
            $variants[$index] = $request + ['cachePath' => $cachePath, 'processed' => false];

            if (!$this->cache->has($cachePath)) {
                $missing[$index] = ['width' => $request['resize'] ? $request['width'] : null, 'format' => $request['format']];
            }
        }

        if ($missing !== []) {
            try {
                $encoded = $this->driver->encode($blob, $orientation, $missing, $this->options->quality);

                foreach ($missing as $index => $request) {
                    if (!isset($encoded[$index]) || !is_string($encoded[$index])) {
                        throw new ImageProcessingFailed("{$this->driver->name()} returned no {$request['format']}");
                    }
                }
            } catch (ImageProcessingFailed $exception) {
                $this->warn('could not process the image, so it is copied without variants: ' . $exception->getMessage(), $source, true);

                return $this->made[$destination] = ['variants' => [], 'width' => null];
            }

            foreach (array_keys($missing) as $index) {
                $this->cache->put($variants[$index]['cachePath'], $encoded[$index]);
                $variants[$index]['processed'] = true;
            }
        }

        foreach ($variants as $variant) {
            $this->used[] = $variant['cachePath'];
            $this->made[$destination]['variants'][] = new Variant($variant['path'], $variant['width'], $variant['format'], $variant['cachePath'], $variant['processed']);
        }

        return $this->made[$destination];
    }

    /**
     * What to make of one image, narrowest first: each configured width below
     * the image's own (never wider), in its own format and then each
     * configured format, then the full size in each configured format.
     *
     * hero.jpg (1600 px) with widths [480] and formats [webp] gives
     * hero-480w.jpg, hero-480w.jpg.webp and hero.jpg.webp.
     *
     * @return array[] Each with path, width, format, extension, resize.
     */
    private function requests(string $destination, string $format, int $width): array
    {
        $formats = [];

        foreach ($this->options->formats as $wanted) {
            if (!$this->driver->canEncode($wanted)) {
                $this->warn("{$this->driver->name()} cannot write {$wanted}: no {$wanted} variants are made", 'config.yml', false);

                continue;
            }
            $formats[] = $wanted;
        }

        $sizes = array_values(array_filter($this->options->widths, function ($wanted) use ($width) {
            return $wanted < $width;
        }));

        $requests = [];

        foreach ($sizes as $size) {
            if ($this->driver->canEncode($format)) {
                $requests[] = [$size, $format, true];
            }
            foreach ($formats as $wanted) {
                if ($wanted !== $format) {
                    $requests[] = [$size, $wanted, true];
                }
            }
        }

        foreach ($formats as $wanted) {
            if ($wanted !== $format) {
                $requests[] = [$width, $wanted, false];
            }
        }

        $directory = dirname($destination);
        $name = pathinfo($destination, PATHINFO_FILENAME);
        $ownExtension = pathinfo($destination, PATHINFO_EXTENSION);
        $planned = [];

        foreach ($requests as [$size, $wanted, $resize]) {
            // Another format keeps the original extension in front of its own
            // (hero.jpg.webp), so hero.jpg and a hero.webp next to it never
            // claim the same variant.
            if ($wanted === $format) {
                $extension = $ownExtension;
                $path = "{$directory}/{$name}-{$size}w.{$extension}";
            } else {
                $extension = $wanted;
                $path = $resize
                    ? "{$directory}/{$name}-{$size}w.{$ownExtension}.{$extension}"
                    : "{$directory}/{$name}.{$ownExtension}.{$extension}";
            }

            if (isset($this->originals[$path]) || isset($this->claimed[$path])) {
                $this->warn("variant {$path} is not made: that path is already taken", $this->originals[$destination], true);

                continue;
            }

            $this->claimed[$path] = true;
            $planned[] = ['path' => $path, 'width' => $size, 'format' => $wanted, 'extension' => $extension, 'resize' => $resize];
        }

        return $planned;
    }

    /**
     * Everything that shapes a variant's bytes. The orientation is read from
     * the source, but how it is read depends on PHP, so it is in the key too.
     */
    private function cacheKey(string $sourceHash, int $orientation, array $request): string
    {
        return hash('xxh128', json_encode([
            self::PIPELINE_VERSION,
            $this->driver->version(),
            $sourceHash,
            $orientation,
            $request['resize'] ? $request['width'] : null,
            $request['format'],
            $this->options->quality,
        ]));
    }

    /**
     * @return array{int, int, int|null} Width and height as displayed (after EXIF
     *         orientation), and the orientation: null when it cannot be read.
     */
    private function measure(string $blob, string $format): array
    {
        $size = getimagesizefromstring($blob);

        if (!is_array($size) || ($size[0] ?? 0) < 1 || ($size[1] ?? 0) < 1) {
            throw new ImageProcessingFailed('unknown image size');
        }

        $orientation = $format === 'jpeg' ? $this->orientation($blob) : 1;

        // 5 to 8 are turned a quarter, so width and height swap.
        return $orientation !== null && $orientation >= 5 ? [$size[1], $size[0], $orientation] : [$size[0], $size[1], $orientation];
    }

    /**
     * @return int|null 1 to 8; null when the JPEG has EXIF data and ext-exif is missing.
     */
    private function orientation(string $blob)
    {
        if ($this->readExif === null) {
            // Without EXIF data there is no orientation to miss.
            return strpos(substr($blob, 0, 65536), "Exif\0\0") === false ? 1 : null;
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $blob);
        rewind($stream);

        try {
            // Broken EXIF is common and harmless: the image is still upright.
            $exif = @($this->readExif)($stream);
        } catch (\Throwable) {
            $exif = false;
        } finally {
            fclose($stream);
        }

        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /**
     * @param string|File $image
     */
    private function destinationOf($image)
    {
        if ($image instanceof File) {
            $destination = array_search($image->getPath(), $this->originals(), true);

            return $destination === false ? null : $destination;
        }

        if (!is_string($image)) {
            return null;
        }

        $destination = ltrim(rawurldecode($image), '/');

        return isset($this->originals()[$destination]) ? $destination : null;
    }

    private function describe($image): string
    {
        if ($image instanceof File) {
            return $image->getPath();
        }

        return is_string($image) ? $image : get_debug_type($image);
    }

    /**
     * A build path as a URL from the site root, safe in a srcset (spaces and
     * commas are encoded).
     */
    private function url(string $path): string
    {
        return '/' . implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    private function warn(string $message, string $location, bool $site)
    {
        if ($this->diagnostics !== null) {
            $this->diagnostics->warn($message, $location, $site);
        }
    }
}
