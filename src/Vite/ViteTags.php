<?php
namespace WackyStudio\Flatblog\Vite;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;

/**
 * The tags `@vite(...)` prints (see Templates\ViteDirective).
 *
 * - Dev (`--vite=dev` and the hot file exists): `@vite/client` and every entry
 *   from the dev server named in the hot file.
 * - Otherwise: the hashed files from Vite's manifest. A JS entry gets its
 *   `<script type="module">`, `modulepreload` links for the chunks it imports,
 *   and stylesheets for the CSS it and those chunks import. A CSS entry gets
 *   its stylesheet.
 *
 * A missing or broken manifest, or an entry it doesn't list, is reported
 * through $warn and prints nothing for that entry.
 *
 * Settings (config.yml, all optional):
 *
 *     vite:
 *       manifest: build/manifest.json   # site-relative
 *       base: /                         # URL prefix for manifest files
 *       hot-file: temp/hot              # site-relative, written by the Vite plugin
 *
 * One instance serves one Blade instance, so one builder in one build: the
 * settings, hot file and manifest are read on first use and then kept.
 */
class ViteTags
{
    const DEFAULT_MANIFEST = 'build/manifest.json';
    const DEFAULT_BASE = '/';
    const DEFAULT_HOT_FILE = 'temp/hot';

    /**
     * @var Filesystem Rooted at the site.
     */
    private $files;

    /**
     * @var ViteMode
     */
    private $mode;

    /**
     * @var callable(): array The `vite:` settings from config.yml.
     */
    private $settings;

    /**
     * @var array|null
     */
    private $resolved;

    /**
     * @var string|null|false The dev-server URL; false until read.
     */
    private $devServer = false;

    /**
     * @var array|string|null The manifest, or the warning that replaces it; null until read.
     */
    private $manifest;

    public function __construct(Filesystem $files, ViteMode $mode, callable $settings)
    {
        $this->files = $files;
        $this->mode = $mode;
        $this->settings = $settings;
    }

    /**
     * @param callable(string): void $warn Receives what went wrong, once per problem per call.
     * @param string|string[] ...$entries Entry paths as Vite knows them, e.g. `resources/js/app.js`.
     */
    public function tags(callable $warn, ...$entries): string
    {
        $entries = $this->entries($entries);

        if ($entries === []) {
            $warn('@vite() was given no entries.');
            return '';
        }

        $devServer = $this->devServer();
        if ($devServer !== null) {
            return $this->devTags($devServer, $entries);
        }

        return $this->manifestTags($entries, $warn);
    }

    private function devTags(string $devServer, array $entries): string
    {
        $tags = [$this->script($devServer . '/@vite/client')];

        foreach ($entries as $entry) {
            $url = $devServer . '/' . $entry;
            $tags[] = $this->isCss($entry) ? $this->stylesheet($url) : $this->script($url);
        }

        return implode("\n", $tags);
    }

    private function manifestTags(array $entries, callable $warn): string
    {
        $manifest = $this->manifest();

        if (is_string($manifest)) {
            $warn($manifest);
            return '';
        }

        $styles = [];
        $preloads = [];
        $scripts = [];

        foreach ($entries as $entry) {
            if (!isset($manifest[$entry]['file'])) {
                $warn(sprintf('Vite manifest %s has no entry "%s". Is it an input in vite.config?', $this->setting('manifest'), $entry));
                continue;
            }

            $chunk = $manifest[$entry];

            if ($this->isCss($chunk['file'])) {
                $styles[$chunk['file']] = true;
                continue;
            }

            $seen = [];
            $this->collect($manifest, $chunk, $styles, $preloads, $seen);
            $scripts[$chunk['file']] = true;
        }

        $tags = [];
        foreach (array_keys($styles) as $file) {
            $tags[] = $this->stylesheet($this->url($file));
        }
        foreach (array_keys($preloads) as $file) {
            if (!isset($scripts[$file])) {
                $tags[] = sprintf('<link rel="modulepreload" href="%s">', $this->attribute($this->url($file)));
            }
        }
        foreach (array_keys($scripts) as $file) {
            $tags[] = $this->script($this->url($file));
        }

        return implode("\n", $tags);
    }

    /**
     * The CSS of $chunk and of everything it imports, and the imported chunks to preload.
     */
    private function collect(array $manifest, array $chunk, array &$styles, array &$preloads, array &$seen)
    {
        foreach ($chunk['css'] ?? [] as $css) {
            $styles[$css] = true;
        }

        foreach ($chunk['imports'] ?? [] as $import) {
            if (isset($seen[$import]) || !isset($manifest[$import]['file'])) {
                continue;
            }
            $seen[$import] = true;
            $preloads[$manifest[$import]['file']] = true;
            $this->collect($manifest, $manifest[$import], $styles, $preloads, $seen);
        }
    }

    /**
     * @return string|null The dev-server URL without a trailing slash, in dev mode when the hot file exists.
     */
    private function devServer()
    {
        if ($this->devServer === false) {
            $this->devServer = null;

            if ($this->mode->allowsDevServer()) {
                $url = $this->read($this->setting('hot-file'));
                $url = $url === null ? '' : rtrim(trim($url), '/');
                $this->devServer = $url === '' ? null : $url;
            }
        }

        return $this->devServer;
    }

    /**
     * @return array|string The manifest, or a warning.
     */
    private function manifest()
    {
        if ($this->manifest === null) {
            $path = $this->setting('manifest');
            $json = $this->read($path);

            if ($json === null) {
                $this->manifest = sprintf('Vite manifest %s not found. Run `vite build` first; until then @vite() prints nothing.', $path);
            } else {
                $manifest = json_decode($json, true);
                $this->manifest = is_array($manifest)
                    ? $manifest
                    : sprintf('Vite manifest %s is not valid JSON.', $path);
            }
        }

        return $this->manifest;
    }

    /**
     * @return string|null
     */
    private function read(string $path)
    {
        try {
            return $this->files->fileExists($path) ? $this->files->read($path) : null;
        } catch (FilesystemException $e) {
            return null;
        }
    }

    private function setting(string $key): string
    {
        if ($this->resolved === null) {
            $settings = ($this->settings)();
            $settings = is_array($settings) ? $settings : [];
            $this->resolved = [
                'manifest' => $this->path($settings['manifest'] ?? self::DEFAULT_MANIFEST),
                'base' => rtrim((string) ($settings['base'] ?? self::DEFAULT_BASE), '/') . '/',
                'hot-file' => $this->path($settings['hot-file'] ?? self::DEFAULT_HOT_FILE),
            ];
        }

        return $this->resolved[$key];
    }

    private function url(string $file): string
    {
        return $this->setting('base') . ltrim($file, '/');
    }

    /**
     * Entries as manifest keys: flattened, without `./` or a leading `/`.
     */
    private function entries(array $entries): array
    {
        $flat = [];
        array_walk_recursive($entries, function ($entry) use (&$flat) {
            $entry = $this->path((string) $entry);
            if ($entry !== '' && !in_array($entry, $flat, true)) {
                $flat[] = $entry;
            }
        });

        return $flat;
    }

    private function path(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        while (strpos($path, './') === 0) {
            $path = substr($path, 2);
        }

        return ltrim($path, '/');
    }

    private function isCss(string $path): bool
    {
        return (bool) preg_match('/\.(css|less|sass|scss|styl|stylus|pcss|postcss)(\?|$)/', $path);
    }

    private function script(string $url): string
    {
        return sprintf('<script type="module" src="%s"></script>', $this->attribute($url));
    }

    private function stylesheet(string $url): string
    {
        return sprintf('<link rel="stylesheet" href="%s">', $this->attribute($url));
    }

    private function attribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
