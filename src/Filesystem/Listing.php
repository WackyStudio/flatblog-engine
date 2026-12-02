<?php
namespace WackyStudio\Flatblog\Filesystem;

use League\Flysystem\FileAttributes;
use League\Flysystem\Filesystem;
use League\Flysystem\StorageAttributes;

/**
 * Directory listings in the shape Flysystem 1 returned them.
 *
 * Flysystem 3 returns attribute objects in adapter order. The builders and
 * settings handlers were written against Flysystem 1, whose listings were
 * arrays with `type`, `path`, `timestamp`, `size` (files only), `dirname`,
 * `basename`, `extension` and `filename`, sorted by path with strcasecmp().
 * That order decides output (sitemap, `dir:` arrays, the first `file:`
 * match, which duplicate image wins), so it is kept here.
 */
class Listing
{
    /**
     * @return array[]
     */
    public static function contents(Filesystem $filesystem, string $directory, bool $deep = false): array
    {
        $listing = [];

        /** @var StorageAttributes $item */
        foreach ($filesystem->listContents($directory, $deep) as $item) {
            $entry = [
                'type' => $item->isFile() ? 'file' : 'dir',
                'path' => $item->path(),
                'timestamp' => $item->lastModified(),
            ];

            if ($item instanceof FileAttributes) {
                $entry['size'] = $item->fileSize();
            }

            $listing[] = $entry + self::pathinfo($item->path());
        }

        usort($listing, function ($a, $b) {
            return strcasecmp($a['path'], $b['path']);
        });

        return $listing;
    }

    /**
     * Flysystem 1's Util::pathinfo(). Flysystem 1 left out `extension` when
     * the name has none, so reading it gave null; here it is null outright.
     */
    private static function pathinfo(string $path): array
    {
        $pathinfo = ['path' => $path];

        $dirname = dirname($path);
        $pathinfo['dirname'] = $dirname === '.' ? '' : $dirname;

        $pathinfo['basename'] = preg_replace('#.*?([^/]+$)#', '$1', rtrim($path, '/'));

        $pathinfo += pathinfo($pathinfo['basename']);

        return $pathinfo + ['extension' => null];
    }
}
