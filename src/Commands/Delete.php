<?php
namespace WackyStudio\Flatblog\Commands;

use League\Flysystem\Filesystem;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use WackyStudio\Flatblog\Cli\AfterChange;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\Entries;
use WackyStudio\Flatblog\Cli\PathGuard;
use WackyStudio\Flatblog\Cli\Reply;
use WackyStudio\Flatblog\Filesystem\Listing;
use WackyStudio\Flatblog\Settings\LegacyYaml;

/**
 * `flatblog delete <path|glob>…`: remove pages or posts, whole entry folders.
 *
 * A dry run unless --yes: it lists what would go (with nested pages, category
 * folders left empty, relations and the front page it breaks) and changes
 * nothing. Globs are matched against entry folders and the folders above them
 * (`posts/*\/*` is every post, `posts/News` every post in News), never against
 * pages/ or posts/ themselves. Nothing is deleted unless every argument matches.
 */
class Delete
{
    public function __invoke(array $paths, OutputInterface $output, Filesystem $filesystem, PathGuard $guard, Entries $entries, AfterChange $after, $yes = false, $json = false)
    {
        $reply = new Reply($output, 'delete', (bool) $json);

        return $reply->guard(function () use ($reply, $output, $filesystem, $guard, $entries, $after, $paths, $yes) {
            // Every argument is confined to the site before anything is read.
            $patterns = array_map(fn ($path) => $guard->relative($path), $paths);
            $all = $entries->all();
            $selected = [];

            foreach ($patterns as $pattern) {
                $matched = $this->match($pattern, $all);

                if ($matched === []) {
                    throw $this->noMatch($pattern, $entries);
                }

                foreach ($matched as $entry) {
                    $selected[$entry['path']] = $entry;
                }
            }

            // Everything inside a selected folder goes with it, selected or not.
            ksort($selected, SORT_STRING);
            $top = [];
            foreach ($all as $entry) {
                foreach (array_keys($selected) as $folder) {
                    if ($entry['path'] === $folder || str_starts_with($entry['path'], $folder . '/')) {
                        $selected[$entry['path']] = $entry;
                    }
                }
            }
            ksort($selected, SORT_STRING);
            foreach ($selected as $folder => $entry) {
                $inside = array_filter(array_keys($selected), fn ($other) => $other !== $folder && str_starts_with($folder, $other . '/'));
                if ($inside === []) {
                    $top[$folder] = $entry;
                }
            }

            $changes = [];
            $warnings = [];
            foreach ($top as $folder => $entry) {
                $files = count(array_filter(Listing::contents($filesystem, $folder, true), fn ($item) => $item['type'] === 'file'));
                $nested = array_filter(array_keys($selected), fn ($other) => str_starts_with($other, $folder . '/'));
                $detail = "{$entry['type']}, {$files} " . ($files === 1 ? 'file' : 'files') . ($nested === [] ? '' : ', with ' . implode(', ', $nested));
                $changes[] = ['action' => 'delete', 'path' => $folder, 'type' => $entry['type'], 'files' => $files, 'detail' => $detail];
            }

            $emptied = $this->emptiedCategories($filesystem, $top);
            foreach ($emptied as $folder) {
                $changes[] = ['action' => 'delete', 'path' => $folder, 'type' => 'category', 'files' => 0, 'detail' => 'category folder left empty'];
            }

            $warnings = array_merge($this->brokenRelations($filesystem, $all, $selected), $this->lostFrontpage($filesystem, $selected));
            $extra = ['entries' => array_values(array_map(fn ($entry) => ['type' => $entry['type'], 'path' => $entry['path']], $selected))];

            if (!$yes) {
                $count = count($selected);

                return $after->dryRun($reply, $output, $changes, $warnings, $extra, "Run again with --yes to delete {$count} " . ($count === 1 ? 'entry' : 'entries') . '.');
            }

            foreach (array_keys($top) as $folder) {
                $filesystem->deleteDirectory($folder);
            }
            foreach ($emptied as $folder) {
                $filesystem->deleteDirectory($folder);
            }

            return $after->finish($reply, $output, $changes, $warnings, $extra);
        });
    }

    /**
     * Entries whose folder, or a folder above it inside pages/ or posts/, matches.
     */
    private function match(string $pattern, array $entries): array
    {
        $matched = [];

        foreach ($entries as $entry) {
            $segments = explode('/', $entry['path']);

            for ($depth = 2; $depth <= count($segments); $depth++) {
                if (fnmatch($pattern, implode('/', array_slice($segments, 0, $depth)), FNM_PATHNAME | FNM_PERIOD)) {
                    $matched[] = $entry;
                    break;
                }
            }
        }

        return $matched;
    }

    private function noMatch(string $pattern, Entries $entries): CliError
    {
        if (in_array($pattern, ['pages', 'posts'], true)) {
            return new CliError('no-match', "delete never removes {$pattern}/ itself.", "To remove every " . rtrim($pattern, 's') . ": flatblog delete '{$pattern}/" . ($pattern === 'posts' ? '*/*' : '*') . "' (quoted).");
        }

        if ($entries->containing($pattern) !== null) {
            return new CliError('not-an-entry', "{$pattern} is a file or folder inside an entry, not a page or post folder.", 'delete removes whole entries. Change single files with your editor, then run flatblog check.');
        }

        return new CliError('no-match', "{$pattern} matches no page or post folder.", 'flatblog list shows the pages and posts. Quote globs: flatblog delete \'posts/News/*\'.');
    }

    /**
     * Category folders (posts/<category>) that hold nothing once the selection is gone.
     */
    private function emptiedCategories(Filesystem $filesystem, array $top): array
    {
        $categories = [];

        foreach ($top as $folder => $entry) {
            $segments = explode('/', $folder);
            if ($entry['type'] === 'post' && count($segments) === 3) {
                $categories[$segments[0] . '/' . $segments[1]] = true;
            }
        }

        $emptied = [];
        foreach (array_keys($categories) as $category) {
            $left = array_filter(Listing::contents($filesystem, $category, true), function ($item) use ($top) {
                foreach (array_keys($top) as $folder) {
                    if ($item['path'] === $folder || str_starts_with($item['path'], $folder . '/')) {
                        return false;
                    }
                }

                return true;
            });

            if ($left === []) {
                $emptied[] = $category;
            }
        }

        return $emptied;
    }

    private function brokenRelations(Filesystem $filesystem, array $all, array $selected): array
    {
        $gone = [];
        foreach ($selected as $entry) {
            if ($entry['type'] === 'post') {
                $gone[basename($entry['path'])] = true;
            }
        }

        $warnings = [];
        foreach ($all as $entry) {
            if ($entry['type'] !== 'post' || isset($selected[$entry['path']])) {
                continue;
            }

            $related = $this->settings($filesystem, $entry['settings'])['related'] ?? null;
            foreach (is_array($related) ? $related : [] as $slug) {
                if (is_string($slug) && isset($gone[$slug])) {
                    $warnings[] = "{$entry['path']} relates to {$slug}; remove it from related: there, or its template gets null.";
                }
            }
        }

        return $warnings;
    }

    private function lostFrontpage(Filesystem $filesystem, array $selected): array
    {
        $config = $filesystem->fileExists('config.yml') ? $this->settings($filesystem, 'config.yml') : [];
        $frontpage = $config['pages']['frontpage'] ?? null;

        foreach ($selected as $entry) {
            // PageEntityFactory's rule for the output path.
            if ($entry['type'] === 'page' && is_string($frontpage) && str_replace('pages/', '', strtolower($entry['path'])) === strtolower($frontpage)) {
                return ["{$entry['path']} is the front page (pages.frontpage in config.yml); without it the build has no build/index.html."];
            }
        }

        return [];
    }

    private function settings(Filesystem $filesystem, string $file): array
    {
        try {
            $parsed = LegacyYaml::parse(preg_replace('/^@import\(.*\)$/mi', '', $filesystem->read($file)));
        } catch (Throwable $e) {
            return [];
        }

        return is_array($parsed) ? $parsed : [];
    }
}
