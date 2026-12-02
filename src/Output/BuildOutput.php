<?php
namespace WackyStudio\Flatblog\Output;

use WackyStudio\Flatblog\Exceptions\KeyMissingInFileArrayException;

/**
 * Everything one build produces, staged in memory before anything in build/ is touched.
 *
 * Paths are relative to build/. Each file is either a string of contents or a
 * SourceFile that is copied from the site.
 */
class BuildOutput
{
    /**
     * @var array<string, string|SourceFile>
     */
    private $files = [];

    /**
     * Stage rendered pages, keyed by URL. `_frontpage` is the site root.
     *
     * @param array $pages URL => HTML
     */
    public function putPages(array $pages)
    {
        foreach ($pages as $url => $content) {
            if (!is_string($url)) {
                throw new KeyMissingInFileArrayException('No key in form of URL path, was given in array');
            }

            $this->put($this->pagePath($url), $content);
        }
    }

    /**
     * Stage files keyed by their path in build/. A later file replaces an earlier one.
     *
     * @param array<string, string|SourceFile> $files
     */
    public function putFiles(array $files)
    {
        foreach ($files as $path => $file) {
            $this->put((string) $path, $file);
        }
    }

    /**
     * @param string|SourceFile $file
     */
    public function put(string $path, $file)
    {
        $this->files[$path] = $file instanceof SourceFile ? $file : (string) $file;
    }

    public function has(string $path): bool
    {
        return array_key_exists($path, $this->files);
    }

    /**
     * @return string|SourceFile|null
     */
    public function get(string $path)
    {
        return $this->files[$path] ?? null;
    }

    /**
     * @return array<string, string|SourceFile> In the order they were first staged.
     */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * The URL `about` is written to `about/index.html`, `_frontpage` to `index.html`.
     */
    private function pagePath(string $url): string
    {
        $pieces = [];

        if ($url !== '_frontpage') {
            $pieces[] = $url;
        }

        $pieces[] = 'index.html';

        return rtrim(implode('/', $pieces), '/');
    }
}
