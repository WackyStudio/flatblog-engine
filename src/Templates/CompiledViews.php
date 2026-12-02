<?php
namespace WackyStudio\Flatblog\Templates;

use League\Flysystem\Filesystem;

/**
 * Blade's compiled views in temp/.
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
    const DIRECTORY = 'temp';

    /**
     * Blade names a compiled view after a hash of its template path.
     */
    const PATTERN = '/^[0-9a-f]{32}(_[0-9a-f]{32})?\.php$/';

    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Delete every compiled view, so the next render compiles from the templates.
     */
    public function clear()
    {
        if (!$this->filesystem->directoryExists(self::DIRECTORY)) {
            return;
        }

        foreach ($this->filesystem->listContents(self::DIRECTORY, false) as $item) {
            if ($item->isFile() && preg_match(self::PATTERN, basename($item->path())) === 1) {
                $this->filesystem->delete($item->path());
            }
        }
    }
}
