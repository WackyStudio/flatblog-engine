<?php
namespace WackyStudio\Flatblog\Images;

use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Images\Drivers\ImageDriver;

/**
 * Hands each build its ImageCatalog, or none when config.yml has no `images:`
 * key, so existing sites take exactly the old path.
 */
class ImagePipeline
{
    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var Config
     */
    private $config;
    /**
     * @var ImageDriver[] In the order `driver: auto` tries them.
     */
    private $drivers;
    /**
     * @var VariantCache
     */
    private $cache;
    /**
     * @var BuildDiagnostics|null
     */
    private $diagnostics;
    /**
     * @var ImageOptions|null
     */
    private $options;

    /**
     * @param ImageDriver[] $drivers
     */
    public function __construct(Filesystem $filesystem, Config $config, array $drivers, VariantCache $cache, ?BuildDiagnostics $diagnostics = null)
    {
        $this->filesystem = $filesystem;
        $this->config = $config;
        $this->drivers = $drivers;
        $this->cache = $cache;
        $this->diagnostics = $diagnostics;
    }

    public function options(): ImageOptions
    {
        // config.yml is read once per process; watch restarts when it changes.
        return $this->options ??= ImageOptions::fromConfig($this->config->all());
    }

    /**
     * A catalog for one build. The listing is read on first use.
     *
     * @param callable $listing Returns Site::images().
     */
    public function catalog(callable $listing): ?ImageCatalog
    {
        $options = $this->options();

        if (!$options->enabled) {
            return null;
        }

        foreach ($options->problems as $problem) {
            $this->warn($problem . '; the default is used', 'config.yml', true);
        }

        return new ImageCatalog($listing, $options, $options->hasVariants() ? $this->driver($options) : null, $this->cache, $this->filesystem, $this->diagnostics);
    }

    /**
     * @return ImageDriver|null Null, with a warning, when none is available.
     */
    private function driver(ImageOptions $options)
    {
        foreach ($this->drivers as $driver) {
            if (($options->driver === 'auto' || $options->driver === $driver->name()) && $driver->available()) {
                return $driver;
            }
        }

        $wanted = $options->driver === 'auto' ? 'the gd or imagick PHP extension' : "the {$options->driver} PHP extension";
        $this->warn("images: widths and formats need {$wanted}; images are copied without variants", 'config.yml', false);

        return null;
    }

    private function warn(string $message, string $location, bool $site)
    {
        if ($this->diagnostics !== null) {
            $this->diagnostics->warn($message, $location, $site);
        }
    }
}
