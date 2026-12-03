<?php
namespace WackyStudio\Flatblog\Agents;

use League\Flysystem\Filesystem;
use Throwable;
use WackyStudio\Flatblog\Settings\LegacyYaml;

/**
 * The files `flatblog agents:init` writes into a site, so coding agents know
 * how to work on it: AGENTS.md (the cross-tool standard), a CLAUDE.md that
 * imports it, and a Claude Code skill.
 *
 * The templates live in the engine (resources/agents/) and hold no site names.
 * `{{site}}` in a template becomes a short summary of this site, read from its
 * config.yml without the Config service, so a site whose config.yml doesn't
 * parse still gets its files.
 */
class AgentKit
{
    /**
     * Path in the site => template in resources/agents/.
     */
    const FILES = [
        'AGENTS.md' => 'AGENTS.md',
        'CLAUDE.md' => 'CLAUDE.md',
        '.claude/skills/flatblog/SKILL.md' => 'skills/flatblog/SKILL.md',
    ];

    const WRITTEN = 'written';
    const OVERWRITTEN = 'overwritten';
    const UNCHANGED = 'unchanged';
    const SKIPPED = 'skipped';

    /**
     * @var Filesystem Rooted at the site.
     */
    private $site;
    /**
     * @var Filesystem Rooted at resources/agents/ in the engine.
     */
    private $templates;

    public function __construct(Filesystem $site, Filesystem $templates)
    {
        $this->site = $site;
        $this->templates = $templates;
    }

    public function isSite(): bool
    {
        return $this->site->fileExists('config.yml');
    }

    /**
     * Write every file. An existing file is replaced only with $force; one that
     * already holds exactly the new content is left alone either way.
     *
     * @return array[] Each `path` (site-relative) and `status`: written, overwritten, unchanged or skipped.
     */
    public function install(bool $force): array
    {
        $results = [];

        foreach ($this->render() as $path => $contents) {
            if (!$this->site->fileExists($path)) {
                $status = self::WRITTEN;
            } elseif ($this->site->read($path) === $contents) {
                $status = self::UNCHANGED;
            } else {
                $status = $force ? self::OVERWRITTEN : self::SKIPPED;
            }

            if ($status === self::WRITTEN || $status === self::OVERWRITTEN) {
                $this->site->write($path, $contents);
            }

            $results[] = ['path' => $path, 'status' => $status];
        }

        return $results;
    }

    /**
     * @return array<string, string> Path in the site => contents.
     */
    public function render(): array
    {
        $files = [];
        $site = $this->summary();

        foreach (self::FILES as $path => $template) {
            $files[$path] = str_replace('{{site}}', $site, $this->templates->read($template));
        }

        return $files;
    }

    /**
     * A Markdown list of what config.yml and the folders say about this site.
     */
    private function summary(): string
    {
        try {
            $config = LegacyYaml::parse($this->site->read('config.yml'));
        } catch (Throwable $exception) {
            return '- `config.yml` could not be read or parsed. Fix it first: run `vendor/bin/flatblog check`.';
        }

        $config = is_array($config) ? $config : [];
        $posts = is_array($config['posts'] ?? null) ? $config['posts'] : [];
        $templates = is_array($posts['templates'] ?? null) ? $posts['templates'] : [];
        $prefix = is_string($posts['prefix'] ?? null) ? $posts['prefix'] : null;
        $lines = [];

        $lines[] = $prefix !== null
            ? "- Posts: `posts/<category>/<post>/` is published at `/{$prefix}/<category>/<post>/`; the post index is `/{$prefix}/`."
            : '- Posts: `posts.prefix` is not set in `config.yml`, which splits post URLs (see `docs/config-yml.md`).';

        foreach (['single', 'all-posts', 'single-category', 'all-categories'] as $role) {
            if (is_string($templates[$role] ?? null)) {
                $lines[] = "- Template for {$role}: `{$templates[$role]}` (`resources/views/" . str_replace('.', '/', $templates[$role]) . '.blade.php`).';
            }
        }

        if (is_int($posts['paginate-lists-at'] ?? null)) {
            $lines[] = "- The post index shows {$posts['paginate-lists-at']} posts per page.";
        }

        $frontpage = $config['pages']['frontpage'] ?? null;
        if (is_string($frontpage)) {
            $lines[] = "- Front page (`/`): `pages/{$frontpage}/`.";
        }

        $lines[] = ($config['markdown'] ?? null) === 'parsedown'
            ? '- Markdown: ParsedownExtra (`markdown: parsedown`), the pre-CommonMark output.'
            : '- Markdown: CommonMark, the default.';
        $lines[] = array_key_exists('images', $config) && $config['images'] !== false
            ? '- Image pipeline: on (`images:` in `config.yml`, see `docs/images.md`).'
            : '- Image pipeline: off; images are copied flat to `/images/` (see `docs/images-and-media.md`).';

        if (array_key_exists('vite', $config)) {
            $lines[] = '- Vite: configured (`vite:` in `config.yml`, see `docs/vite.md`).';
        }

        $folders = array_values(array_filter(['pages', 'posts', 'resources/views', 'media'], function ($folder) {
            return $this->site->directoryExists($folder);
        }));
        $lines[] = '- Folders present: ' . ($folders === [] ? 'none yet' : '`' . implode('/`, `', $folders) . '/`') . '.';

        return implode("\n", $lines);
    }
}
