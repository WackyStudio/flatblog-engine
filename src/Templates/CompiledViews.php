<?php
namespace WackyStudio\Flatblog\Templates;

use Composer\InstalledVersions;
use League\Flysystem\Filesystem;

/**
 * Blade's compiled views, in a folder of temp/ named after the installed
 * engine version (see forEngine()). An engine upgrade therefore never renders
 * templates compiled by the previous engine, and nobody has to delete temp/.
 *
 * Blade decides whether a compiled view is stale by comparing whole-second
 * mtimes, and when a view is compiled again to the same code it moves the
 * compiled file's mtime one second past the template's. PagesBuilder and
 * PostsBuilder each have their own Blade, so one build can do exactly that.
 * A template saved again in that same second is then older than its compiled
 * view, and Blade keeps rendering the previous version. A long-running watch
 * process hits this whenever a template is saved twice within a second, so it
 * clears the compiled views before building a batch that changed templates.
 */
class CompiledViews
{
    const PACKAGE = 'wackystudio/flatblog-engine';

    /**
     * Blade names a compiled view after a hash of its template path.
     */
    const PATTERN = '/^[0-9a-f]{32}(_[0-9a-f]{32})?\.php$/';

    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var string Relative to the site root, e.g. `temp/views-1a2b3c4d5e6f`.
     */
    private $directory;

    public function __construct(Filesystem $filesystem, string $directory)
    {
        $this->filesystem = $filesystem;
        $this->directory = $directory;
    }

    /**
     * The folder for the engine Composer installed: `temp/views-` plus a short
     * hash of its exact version (commit reference, else version string).
     */
    public static function forEngine(): string
    {
        $version = 'unknown';

        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
            $version = InstalledVersions::getReference(self::PACKAGE) ?? InstalledVersions::getPrettyVersion(self::PACKAGE) ?? $version;
        }

        return self::folder($version);
    }

    public static function folder(string $version): string
    {
        return 'temp/views-' . substr(sha1($version), 0, 12);
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Delete every compiled view, so the next render compiles from the templates.
     */
    public function clear()
    {
        if (!$this->filesystem->directoryExists($this->directory)) {
            return;
        }

        foreach ($this->filesystem->listContents($this->directory, false) as $item) {
            if ($item->isFile() && preg_match(self::PATTERN, basename($item->path())) === 1) {
                $this->filesystem->delete($item->path());
            }
        }
    }
}
