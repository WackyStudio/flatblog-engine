<?php
namespace WackyStudio\Flatblog\Cli;

/**
 * Confines every path a CLI command is given to the site root.
 *
 * A path is accepted when it is relative without `..` segments, or absolute and
 * inside the site, and when no symlink on the way leads out of the site. The
 * result is site-relative with forward slashes.
 *
 * Flysystem already refuses `..` that climbs out of its root, but it follows
 * symlinks, so the real path of the deepest existing part is checked here with
 * PHP's realpath(), file_exists() and is_link(). This is an exception to
 * invariant 6 (all file I/O through Flysystem), proposed in Wave 9: it only
 * inspects paths, it never reads or writes contents.
 */
class PathGuard
{
    /**
     * @var string
     */
    private $root;

    public function __construct(string $root)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
    }

    /**
     * @throws CliError unsafe-path
     */
    public function relative(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new CliError('unsafe-path', 'An empty path is not allowed.');
        }

        $path = str_replace('\\', '/', $path);

        if (str_starts_with($path, '/')) {
            $path = $this->stripRoot($path);
        }

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                throw new CliError('unsafe-path', "\"{$path}\" contains \"..\": paths must stay inside the site.", 'Give the path relative to the site root, e.g. posts/News/launch-day.');
            }
            $segments[] = $segment;
        }

        if ($segments === []) {
            throw new CliError('unsafe-path', 'The site root itself is not allowed here.', 'Name a page or post folder, e.g. pages/about.');
        }

        $relative = implode('/', $segments);
        $this->assertNoSymlinkEscape($relative);

        return $relative;
    }

    public function root(): string
    {
        return $this->root;
    }

    private function stripRoot(string $absolute): string
    {
        foreach (array_unique([$this->root, $this->realRoot()]) as $root) {
            if ($absolute === $root) {
                return '';
            }
            if (str_starts_with($absolute, $root . '/')) {
                return substr($absolute, strlen($root) + 1);
            }
        }

        throw new CliError('unsafe-path', "\"{$absolute}\" is outside the site.", 'Run flatblog in the site root and give paths inside it.');
    }

    /**
     * The deepest part of the path that exists must really be inside the site.
     */
    private function assertNoSymlinkEscape(string $relative)
    {
        $realRoot = $this->realRoot();
        $candidate = $this->root . '/' . $relative;

        while (!file_exists($candidate) && !is_link($candidate) && $candidate !== $this->root) {
            $candidate = dirname($candidate);
        }

        $real = realpath($candidate);

        if ($real === false || ($real !== $realRoot && !str_starts_with($real, $realRoot . '/'))) {
            throw new CliError('unsafe-path', "\"{$relative}\" leads outside the site through a symlink.", 'Only paths that really live inside the site can be changed.');
        }
    }

    private function realRoot(): string
    {
        $real = realpath($this->root);

        return $real === false ? $this->root : $real;
    }
}
