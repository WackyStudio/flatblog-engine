<?php
namespace WackyStudio\Flatblog\Commands;

use League\Flysystem\Filesystem;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use WackyStudio\Flatblog\Builders\ImageFolderBuilder;
use WackyStudio\Flatblog\Cli\AfterChange;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\Entries;
use WackyStudio\Flatblog\Cli\ImageSources;
use WackyStudio\Flatblog\Cli\PathGuard;
use WackyStudio\Flatblog\Cli\Reply;
use WackyStudio\Flatblog\Cli\YamlLines;
use WackyStudio\Flatblog\Images\ImageCatalog;
use WackyStudio\Flatblog\Images\ImageOptions;
use WackyStudio\Flatblog\Makers\PostMaker;
use WackyStudio\Flatblog\Settings\LegacyYaml;

/**
 * `flatblog add:images <entry> <files…>`: copy images into a page's or post's
 * images/ folder and reference them where the site format allows.
 *
 * - A post's image settings that still hold create:post's placeholders get
 *   the first image's URL.
 * - `--set=key` sets a top-level setting to the first image's URL,
 *   `--set=key=name.jpg` to that image's URL.
 * - `--markdown` appends `![](url)` for each image to the entry's content file.
 *
 * It never overwrites a different image without --yes (it prints a dry run
 * instead); an identical one is left as it is.
 */
class AddImages
{
    public function __invoke($entry, array $files, OutputInterface $output, Filesystem $filesystem, PathGuard $guard, Entries $entries, ImageSources $sources, AfterChange $after, array $set = [], $markdown = false, $yes = false, $json = false)
    {
        $reply = new Reply($output, 'add:images', (bool) $json);

        return $reply->guard(function () use ($reply, $output, $filesystem, $guard, $entries, $sources, $after, $entry, $files, $set, $markdown, $yes) {
            $target = $entries->containing($guard->relative($entry));

            if ($target === null) {
                throw new CliError('not-an-entry', "{$entry} is not a page or post folder (one with a settings.yml).", 'flatblog list shows the pages and posts.');
            }

            $options = ImageOptions::fromConfig($this->parse($filesystem, 'config.yml'));
            $folder = $target['path'] . '/images';
            $guard->relative($folder);

            $images = [];
            $changes = [];
            $warnings = [];
            $overwrites = 0;

            foreach ($files as $file) {
                $image = $sources->read($file);
                $this->assertCopied($image['name'], $options);

                $destination = "{$folder}/{$image['name']}";
                $exists = $filesystem->fileExists($destination);
                $same = $exists && $filesystem->read($destination) === $image['contents'];
                $overwrites += $exists && !$same ? 1 : 0;

                $url = $options->nested ? "/images/{$target['path']}/{$image['name']}" : "/images/{$image['name']}";
                $images[$image['name']] = $image + ['path' => $destination, 'url' => $url, 'write' => !$same];
                $changes[] = ['action' => $same ? 'unchanged' : ($exists ? 'replace' : 'copy'), 'path' => $destination, 'detail' => $url];

                if (!$options->nested) {
                    $warnings = array_merge($warnings, $this->nameClashes($filesystem, $entries, $target, $image));
                }
            }

            $settings = $filesystem->read($target['settings']);
            $edited = $this->references($filesystem, $target, $settings, $images, $set, $changes);

            $content = null;
            if ($markdown) {
                $content = $this->contentFile($filesystem, $target, $settings);
                $changes[] = ['action' => 'edit', 'path' => $content, 'detail' => 'appended ' . count($images) . ' Markdown image(s)'];
            }

            $extra = ['entry' => $target['path'], 'images' => array_values(array_map(fn ($image) => ['name' => $image['name'], 'path' => $image['path'], 'url' => $image['url']], $images))];

            if ($overwrites > 0 && !$yes) {
                return $after->dryRun($reply, $output, $changes, $warnings, $extra, "Run again with --yes to replace {$overwrites} existing " . ($overwrites === 1 ? 'image' : 'images') . '.');
            }

            foreach ($images as $image) {
                if ($image['write']) {
                    $filesystem->write($image['path'], $image['contents']);
                }
            }

            if ($edited !== $settings) {
                $filesystem->write($target['settings'], $edited);
            }

            if ($content !== null) {
                $lines = array_map(fn ($image) => '![](' . str_replace(' ', '%20', $image['url']) . ')', $images);
                $filesystem->write($content, rtrim($filesystem->read($content), "\n") . "\n\n" . implode("\n\n", $lines) . "\n");
            }

            return $after->finish($reply, $output, $changes, $warnings, $extra);
        });
    }

    /**
     * A build copies only these, so anything else would be added for nothing.
     */
    private function assertCopied(string $name, ImageOptions $options)
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        if ($options->enabled ? in_array(strtolower($extension), ImageCatalog::EXTENSIONS, true) : in_array($extension, ImageFolderBuilder::EXTENSIONS, true)) {
            return;
        }

        throw new CliError('not-copied', "A build would not copy {$name}: " . ($options->enabled
            ? 'its extension is not one of ' . implode(', ', ImageCatalog::EXTENSIONS) . '.'
            : 'without images: in config.yml only lowercase ' . implode(', ', ImageFolderBuilder::EXTENSIONS) . ' are copied.'),
            'Rename the file (e.g. photo.JPG or photo.jpeg to photo.jpg) and add it again.');
    }

    /**
     * Flat image URLs: another entry's image with the same name and other
     * content means one of the two is not copied.
     */
    private function nameClashes(Filesystem $filesystem, Entries $entries, array $target, array $image): array
    {
        $warnings = [];

        foreach ($entries->all() as $entry) {
            $other = "{$entry['path']}/images/{$image['name']}";

            if ($entry['path'] !== $target['path'] && $filesystem->fileExists($other) && $filesystem->read($other) !== $image['contents']) {
                $warnings[] = "{$other} has the same name, so build/images/{$image['name']} is only one of them. Rename this image, or set images.nested: true in config.yml.";
            }
        }

        return $warnings;
    }

    /**
     * The settings.yml after setting image keys.
     */
    private function references(Filesystem $filesystem, array $target, string $settings, array $images, array $set, array &$changes): string
    {
        $first = reset($images);
        $assign = [];

        foreach ($set as $item) {
            [$key, $name] = array_pad(explode('=', $item, 2), 2, null);

            if (!preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
                throw new CliError('invalid-key', "--set={$item}: \"{$key}\" is not a settings key.", 'E.g. --set=image or --set=thumbnail=thumb.jpg.');
            }
            if ($name !== null && !isset($images[$name])) {
                throw new CliError('invalid-key', "--set={$item}: {$name} is not one of the images given.", 'Name one of: ' . implode(', ', array_keys($images)) . '.');
            }

            $assign[$key] = $name === null ? $first['url'] : $images[$name]['url'];
        }

        if ($set === [] && $target['type'] === 'post') {
            foreach (PostMaker::IMAGE_PLACEHOLDERS as $key => $placeholder) {
                $value = YamlLines::topLevelValue($settings, $key);
                if ($value !== null && trim($value, '\'"') === $placeholder) {
                    $assign[$key] = $first['url'];
                }
            }
        }

        $edited = $settings;
        foreach ($assign as $key => $url) {
            if (YamlLines::topLevelValue($settings, $key) === null && str_contains($settings, '@import(')
                && array_key_exists($key, $this->parse($filesystem, $target['settings'], true))) {
                throw new CliError('settings-edit', "{$key} is set in a file that {$target['settings']} imports.", 'Set it there by hand.');
            }

            $edited = YamlLines::setTopLevel($edited, $key, $url);
            $changes[] = ['action' => 'edit', 'path' => $target['settings'], 'detail' => "{$key}: {$url}"];
        }

        try {
            LegacyYaml::parse(preg_replace('/^@import\(.*\)$/mi', '', $edited));
        } catch (Throwable $e) {
            throw new CliError('settings-edit', "Setting image keys would break {$target['settings']}: " . $e->getMessage(), 'Set the keys by hand.');
        }

        return $edited;
    }

    private function contentFile(Filesystem $filesystem, array $target, string $settings): string
    {
        $value = trim((string) YamlLines::topLevelValue($settings, 'content'), '\'"');

        if (!str_starts_with($value, 'file:') || !str_ends_with(strtolower($value), '.md')) {
            throw new CliError('no-markdown', "{$target['settings']} has no content: file:<name>.md to append images to.", 'Leave out --markdown, or add the images to a template or setting yourself.');
        }

        $file = $target['path'] . '/' . substr($value, strlen('file:'));

        if (!$filesystem->fileExists($file)) {
            throw new CliError('no-markdown', "{$file} does not exist.", 'Run flatblog check.');
        }

        return $file;
    }

    /**
     * @param bool $imports Replace @import lines with the files they name.
     */
    private function parse(Filesystem $filesystem, string $file, bool $imports = false): array
    {
        if (!$filesystem->fileExists($file)) {
            return [];
        }

        $text = $filesystem->read($file);

        if ($imports) {
            $folder = dirname($file);
            $text = preg_replace_callback('/@import\((.*)\)/i', function ($match) use ($filesystem, $folder) {
                return $filesystem->fileExists("{$folder}/{$match[1]}") ? $filesystem->read("{$folder}/{$match[1]}") : '';
            }, $text);
        }

        try {
            $parsed = LegacyYaml::parse($imports ? $text : preg_replace('/^@import\(.*\)$/mi', '', $text));
        } catch (Throwable $e) {
            return [];
        }

        return is_array($parsed) ? $parsed : [];
    }
}
