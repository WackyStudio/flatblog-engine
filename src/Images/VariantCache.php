<?php
namespace WackyStudio\Flatblog\Images;

use League\Flysystem\Filesystem;

/**
 * Processed variants in temp/images/, named by a hash of the source's content
 * and everything that shapes the output (see ImageCatalog::cacheKey()). An
 * entry never goes stale: a changed source or option is a different name.
 *
 * Every build records the entries it used in an index; the next build deletes
 * the entries the previous one used and it does not. The folder is safe to
 * delete at any time; the next build fills it again.
 */
class VariantCache
{
    const DIRECTORY = 'temp/images';
    const INDEX = 'temp/images/index.json';

    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    public function path(string $key, string $extension): string
    {
        return self::DIRECTORY . '/' . substr($key, 0, 2) . '/' . $key . '.' . $extension;
    }

    public function has(string $path): bool
    {
        return $this->filesystem->fileExists($path);
    }

    /**
     * Written under a temporary name and then moved, so a build stopped
     * halfway never leaves a truncated entry that later builds would serve.
     */
    public function put(string $path, string $contents)
    {
        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $this->filesystem->write($temporary, $contents);
        $this->filesystem->move($temporary, $path);
    }

    /**
     * Delete what the previous build used and this one did not, and remember
     * what this one used.
     *
     * @param string[] $used Cache paths.
     *
     * @return string[] The deleted paths.
     */
    public function prune(array $used): array
    {
        $previous = [];

        if ($this->filesystem->fileExists(self::INDEX)) {
            $index = json_decode($this->filesystem->read(self::INDEX), true);
            $previous = is_array($index) ? array_values(array_filter($index, 'is_string')) : [];
        }

        $used = array_values(array_unique($used));
        sort($used, SORT_STRING);
        $deleted = [];

        foreach (array_diff($previous, $used) as $path) {
            // Only paths inside the cache, whatever the index says.
            if (strpos($path, self::DIRECTORY . '/') === 0 && strpos($path, '..') === false && $this->filesystem->fileExists($path)) {
                $this->filesystem->delete($path);
                $deleted[] = $path;
            }
        }

        if ($used !== $previous || !$this->filesystem->fileExists(self::INDEX)) {
            $this->filesystem->write(self::INDEX, json_encode($used, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        return $deleted;
    }
}
