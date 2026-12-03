<?php
namespace WackyStudio\Flatblog\Cli;

use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Filesystem\Listing;

/**
 * The site's entries: every folder under pages/ or posts/ that holds a
 * settings.yml, the rule RawEntityFactory reads them by, in the same order.
 * Nothing is parsed, so this works on a site that doesn't build.
 */
class Entries
{
    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * @return array[] Each `type` (page or post), `path` (the folder, site-relative) and `settings` (its settings.yml).
     */
    public function all(): array
    {
        return array_merge($this->of('page', 'pages'), $this->of('post', 'posts'));
    }

    /**
     * The entry a site-relative path belongs to: the deepest entry folder that
     * is the path or contains it. Null when there is none.
     */
    public function containing(string $path): ?array
    {
        $best = null;

        foreach ($this->all() as $entry) {
            if (($path === $entry['path'] || str_starts_with($path, $entry['path'] . '/'))
                && ($best === null || strlen($entry['path']) > strlen($best['path']))) {
                $best = $entry;
            }
        }

        return $best;
    }

    private function of(string $type, string $root): array
    {
        // RawEntityFactory groups the listing's files by folder, so folders come
        // in the order of their first file.
        $folders = [];

        foreach (Listing::contents($this->filesystem, $root, true) as $item) {
            if ($item['type'] !== 'file') {
                continue;
            }

            $folders[$item['dirname']] = $folders[$item['dirname']] ?? false;

            if ($item['basename'] === 'settings.yml') {
                $folders[$item['dirname']] = $item['path'];
            }
        }

        $entries = [];

        foreach ($folders as $folder => $settings) {
            if ($settings !== false) {
                $entries[] = ['type' => $type, 'path' => $folder, 'settings' => $settings];
            }
        }

        return $entries;
    }
}
