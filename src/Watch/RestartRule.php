<?php
namespace WackyStudio\Flatblog\Watch;

/**
 * Which changes a running watch process cannot pick up, so it must restart:
 *
 * - `config.yml` and `composer.lock` at the site root: Config reads config.yml
 *   once per process, and a lock change means other installed code.
 * - anything under the site's `vendor/`: installed code is already loaded.
 * - the engine itself (its `src/`, the `flatblog` script, its `composer.json`
 *   and `composer.lock`), wherever it lives: an engine installed from a path
 *   repository is a symlink in vendor/, and editors report the real path.
 *
 * Paths may be site-relative or absolute.
 */
class RestartRule
{
    const SITE_FILES = ['config.yml', 'composer.lock'];
    const ENGINE_FILES = ['flatblog', 'composer.json', 'composer.lock'];

    /**
     * @var string
     */
    private $siteRoot;
    /**
     * @var string
     */
    private $engineRoot;

    public function __construct(string $siteRoot, string $engineRoot)
    {
        $this->siteRoot = $this->real($siteRoot);
        $this->engineRoot = $this->real($engineRoot);
    }

    /**
     * @param string[] $paths
     *
     * @return string[] The paths, as given, that require a restart.
     */
    public function pathsRequiringRestart(array $paths): array
    {
        return array_values(array_filter($paths, function ($path) {
            return $this->requiresRestart($path);
        }));
    }

    public function requiresRestart(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        $absolute = $this->isAbsolute($path) ? $path : $this->siteRoot . '/' . $path;

        foreach (array_unique([$this->normalize($absolute), $this->real($absolute)]) as $candidate) {
            $site = $this->relativeTo($candidate, $this->siteRoot);

            if ($site !== null && (in_array($site, self::SITE_FILES, true) || $this->isUnder($site, 'vendor'))) {
                return true;
            }

            $engine = $this->relativeTo($candidate, $this->engineRoot);

            if ($engine !== null && (in_array($engine, self::ENGINE_FILES, true) || $this->isUnder($engine, 'src'))) {
                return true;
            }
        }

        return false;
    }

    private function isUnder(string $relative, string $directory): bool
    {
        return $relative === $directory || strpos($relative, $directory . '/') === 0;
    }

    /**
     * @return string|null $path relative to $root, or null when it is not inside it.
     */
    private function relativeTo(string $path, string $root)
    {
        if (strpos($path, $root . '/') !== 0) {
            return null;
        }

        return substr($path, strlen($root) + 1);
    }

    private function isAbsolute(string $path): bool
    {
        return strpos($path, '/') === 0 || preg_match('#^[A-Za-z]:/#', $path) === 1;
    }

    /**
     * Resolve `.`, `..` and repeated slashes without touching the disk.
     */
    private function normalize(string $path): string
    {
        $parts = [];

        foreach (explode('/', $path) as $index => $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && ($part !== '' || $index === 0)) {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /**
     * The real path, with symlinks resolved, of $path or of its nearest existing
     * parent (a deleted file has no real path of its own).
     */
    private function real(string $path): string
    {
        $path = $this->normalize(str_replace('\\', '/', $path));
        $rest = '';

        while (($real = realpath($path)) === false) {
            $parent = dirname($path);

            if ($parent === $path) {
                return $path . $rest;
            }

            $rest = '/' . basename($path) . $rest;
            $path = $parent;
        }

        return rtrim(str_replace('\\', '/', $real), '/') . $rest;
    }
}
