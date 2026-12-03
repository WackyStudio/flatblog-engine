<?php
namespace WackyStudio\Flatblog\Cli;

use League\Flysystem\Filesystem;

/**
 * `flatblog explain <path>`: which outputs a source file affects.
 *
 * Read from the site model without rendering, so it is conservative where a
 * build decides at render time: a post may move between list pages, so a post
 * names every list page; a view names every page that uses it directly or
 * through @extends, @include, @each or @component.
 */
class Explainer
{
    public function __construct(private Filesystem $filesystem, private PathGuard $guard, private Entries $entries, private Views $views, private SiteIndex $index)
    {
    }

    /**
     * @return array `path`, `kind`, `entry` (or null), `all` (bool: every output),
     *               `outputs` (each `output`, `url` or null, `reason`), `sources`
     *               (for a build/ path), `referencedBy` (for an image) and `note`.
     */
    public function explain(string $path): array
    {
        $path = $this->guard->relative($path);

        if (in_array($path, ['config.yml', 'composer.json', 'composer.lock'], true) || str_starts_with($path, 'vendor/')) {
            return $this->answer($path, $path === 'config.yml' ? 'config' : 'engine', [], true,
                'Every output can change. A running watch --stdio restarts for this path.');
        }

        if (str_starts_with($path, Views::ROOT . '/')) {
            return $this->template($path);
        }

        if ($path === 'build' || str_starts_with($path, 'build/')) {
            return $this->output($path);
        }

        if (str_starts_with($path, 'media/')) {
            return $this->copied($path, 'media', 'copied as it is');
        }

        if (preg_match('#^(pages|posts)(/|$)#', $path)) {
            return $this->content($path);
        }

        return $this->answer($path, 'other', [], false, 'The engine does not read this path; it affects no output.');
    }

    private function template(string $path): array
    {
        $name = $this->views->nameOf($path);

        if ($name === null) {
            return $this->answer($path, 'other', [], false, 'Not a Blade view (resources/views/…/*.blade.php); the engine does not read it.');
        }

        $views = $this->views->dependents($name);
        $outputs = [];

        foreach ($this->index->rendered() as $item) {
            if (in_array(str_replace('/', '.', $item['template']), $views, true)) {
                $outputs[] = $this->item($item, $item['template'] === $name ? "rendered with {$name}" : "rendered with {$item['template']}, which uses {$name}");
            }
        }

        return $this->answer($path, 'template', $outputs, false, 'Views using it: ' . implode(', ', $views) . '.') + ['view' => $name];
    }

    private function output(string $path): array
    {
        $sources = [];

        foreach ($this->index->rendered() as $item) {
            if ($item['output'] === $path || $path === 'build' || str_starts_with($item['output'], $path . '/')) {
                $sources[] = ['source' => $item['source'] ?? null, 'output' => $item['output'], 'template' => $item['template']];
            }
        }

        foreach ($this->index->files() as $output => $source) {
            if ($output === $path || $path === 'build' || str_starts_with($output, $path . '/')) {
                $sources[] = ['source' => $source, 'output' => $output, 'template' => null];
            }
        }

        $note = $sources === []
            ? 'The engine does not produce this path. Files under build/ it does not own (Vite or Mix output) are left alone.'
            : 'Edit the sources, not build/: the next build overwrites it.';

        return $this->answer($path, 'output', [], false, $note) + ['sources' => $sources];
    }

    private function content(string $path): array
    {
        $entry = $this->entries->containing($path);

        if ($entry !== null && preg_match('#^' . preg_quote($entry['path'], '#') . '/images(/|$)#', $path)) {
            return $this->copied($path, 'image', 'copied image');
        }

        if ($entry !== null) {
            $note = $path === $entry['path'] || str_ends_with($path, '/settings.yml')
                ? null
                : "Part of {$entry['path']}; it affects these outputs if settings.yml references it (file:, dir:, @import).";
            $answer = $this->answer($path, $entry['type'], $this->entryOutputs($entry), false, $note);
            $answer['entry'] = $this->find($entry['path']);

            return $answer;
        }

        $inside = array_filter($this->entries->all(), fn ($e) => str_starts_with($e['path'], rtrim($path, '/') . '/'));

        if ($inside === []) {
            return $this->answer($path, 'other', [], false, 'Not inside a page or post folder (one with a settings.yml); the engine does not read it.');
        }

        $outputs = [];
        foreach ($inside as $entry) {
            $outputs = array_merge($outputs, $this->entryOutputs($entry));
        }

        return $this->answer($path, 'folder', $this->unique($outputs), false, count($inside) . ' entries: ' . implode(', ', array_column($inside, 'path')) . '.');
    }

    private function entryOutputs(array $entry): array
    {
        $index = $this->index->index();
        $item = $this->find($entry['path']);
        $outputs = [$this->item($item, $entry['type'] === 'page' ? 'the page' : 'the post')];

        if ($entry['type'] === 'post') {
            foreach ($index['categories'] as $category) {
                if ($category['name'] === $item['category']) {
                    $outputs[] = $this->item($category, 'its category page');
                }
            }
            foreach ($index['lists'] as $list) {
                $outputs[] = $this->item($list, $list['type'] === 'list' ? 'a list of posts' : 'the list of categories');
            }
            foreach ($index['posts'] as $post) {
                if (in_array($item['slug'], $post['related'], true) && $post['source'] !== $item['source']) {
                    $outputs[] = $this->item($post, "{$post['source']} relates to it");
                }
            }
        }

        if ($index['sitemap'] !== null) {
            $outputs[] = ['output' => $index['sitemap'], 'url' => null, 'reason' => 'the sitemap lists it'];
        }

        return $outputs;
    }

    private function copied(string $path, string $kind, string $reason): array
    {
        $outputs = [];

        foreach ($this->index->files() as $output => $source) {
            if ($source === $path || str_starts_with($source, $path . '/')) {
                $outputs[] = ['output' => $output, 'url' => '/' . substr($output, strlen('build/')), 'reason' => $reason];
            }
        }

        $answer = $this->answer($path, $kind, $outputs, false, $outputs === [] ? 'A build does not copy it (not an image type it copies, or another image with the same name wins).' : null);

        if ($kind === 'image') {
            $answer['referencedBy'] = $this->referencesTo(array_column($outputs, 'url'));
        }

        return $answer;
    }

    /**
     * Settings files that mention one of the URLs (with or without the leading slash).
     */
    private function referencesTo(array $urls): array
    {
        $found = [];

        foreach ($this->entries->all() as $entry) {
            $text = $this->filesystem->read($entry['settings']);

            foreach ($urls as $url) {
                if (preg_match('#(^|[\s\'"(])/?' . preg_quote(ltrim($url, '/'), '#') . '([\s\'")]|$)#m', $text)) {
                    $found[] = $entry['settings'];
                    break;
                }
            }
        }

        return $found;
    }

    private function find(string $source): ?array
    {
        foreach (array_merge($this->index->index()['pages'], $this->index->index()['posts']) as $item) {
            if ($item['source'] === $source) {
                return $item;
            }
        }

        return null;
    }

    private function item(array $item, string $reason): array
    {
        return ['output' => $item['output'], 'url' => $item['url'], 'reason' => $reason];
    }

    private function unique(array $outputs): array
    {
        $seen = [];

        return array_values(array_filter($outputs, function ($output) use (&$seen) {
            return !isset($seen[$output['output']]) && ($seen[$output['output']] = true);
        }));
    }

    private function answer(string $path, string $kind, array $outputs, bool $all, ?string $note): array
    {
        return ['path' => $path, 'kind' => $kind, 'entry' => null, 'all' => $all, 'outputs' => $outputs, 'note' => $note];
    }
}
