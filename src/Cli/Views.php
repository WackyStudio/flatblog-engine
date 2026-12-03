<?php
namespace WackyStudio\Flatblog\Cli;

use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Filesystem\Listing;

/**
 * The site's Blade views (resources/views), by the names settings.yml and
 * config.yml use: `posts.single` is resources/views/posts/single.blade.php.
 */
class Views
{
    const ROOT = 'resources/views';

    /**
     * Directives that pull in another view by name.
     */
    const INCLUDES = '/@(?:extends|include|includeIf|includeWhen|includeUnless|includeFirst|each|component)\s*\((.*?)\)/s';

    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var array<string, string>|null Read once; one Views is made per command run.
     */
    private $views;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * @return array<string, string> View name => site-relative file, sorted by name.
     */
    public function all(): array
    {
        if ($this->views !== null) {
            return $this->views;
        }

        $views = [];

        foreach (Listing::contents($this->filesystem, self::ROOT, true) as $item) {
            if ($item['type'] !== 'file' || !preg_match('#^' . self::ROOT . '/(.+?)(\.blade)?\.php$#', $item['path'], $match)) {
                continue;
            }

            $name = str_replace('/', '.', $match[1]);

            // Blade prefers .blade.php when both exist.
            if (!isset($views[$name]) || str_ends_with($item['path'], '.blade.php')) {
                $views[$name] = $item['path'];
            }
        }

        ksort($views, SORT_STRING);

        return $this->views = $views;
    }

    public function exists($name): bool
    {
        return is_string($name) && array_key_exists($this->normalise($name), $this->all());
    }

    /**
     * The view a site-relative file defines, or null.
     */
    public function nameOf(string $path): ?string
    {
        $name = array_search($path, $this->all(), true);

        return $name === false ? null : $name;
    }

    /**
     * The view and every view that uses it, directly or through others, via
     * @extends, @include, @each or @component.
     *
     * @return string[] Sorted names.
     */
    public function dependents(string $name): array
    {
        $usedBy = [];

        foreach ($this->all() as $view => $file) {
            preg_match_all(self::INCLUDES, $this->filesystem->read($file), $matches);

            foreach ($matches[1] as $arguments) {
                preg_match_all('/[\'"]([\w.\-\/]+)[\'"]/', $arguments, $names);

                foreach ($names[1] as $used) {
                    $usedBy[$this->normalise($used)][] = $view;
                }
            }
        }

        $found = [$name => true];
        $queue = [$name];

        while ($queue !== []) {
            foreach ($usedBy[array_shift($queue)] ?? [] as $view) {
                if (!isset($found[$view])) {
                    $found[$view] = true;
                    $queue[] = $view;
                }
            }
        }

        $names = array_keys($found);
        sort($names, SORT_STRING);

        return $names;
    }

    private function normalise(string $name): string
    {
        return str_replace('/', '.', $name);
    }
}
