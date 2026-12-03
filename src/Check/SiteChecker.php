<?php
namespace WackyStudio\Flatblog\Check;

use League\Flysystem\Filesystem;
use Psr\Container\ContainerInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Throwable;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Cli\Entries;
use WackyStudio\Flatblog\Cli\Views;
use WackyStudio\Flatblog\Cli\YamlLines;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Events\DiagnosticRaised;
use WackyStudio\Flatblog\Exceptions\DirectoryReferenceInSettingsNotFoundException;
use WackyStudio\Flatblog\Exceptions\FileReferencedInSettingsNotFoundException;
use WackyStudio\Flatblog\Exceptions\ImportedFileInSettingsFileNotFound;
use WackyStudio\Flatblog\Output\BuildOutput;
use WackyStudio\Flatblog\Schema\SchemaValidator;
use WackyStudio\Flatblog\Schema\SiteSchema;
use WackyStudio\Flatblog\Settings\LegacyYaml;
use WackyStudio\Flatblog\Settings\SettingsImportsHandler;
use WackyStudio\Flatblog\Settings\SettingsReferencesHandler;

/**
 * `flatblog check`: everything a build would complain about, without writing
 * to build/ (docs/cli.md).
 *
 * 1. config.yml and every settings.yml are read on their own and checked
 *    against SiteSchema, their references and the views they name. A build
 *    stops at the first broken entry; this reports all of them, each with its
 *    file and line and a hint.
 * 2. When that found no error, the site is staged in memory exactly as a build
 *    does (Builder::stage()), which reports the template and content warnings
 *    and any exception. Blade's compile cache in temp/ is written, as always.
 * 3. Image URLs in settings (`/images/x.jpg`) are checked against what the
 *    build would produce.
 */
class SiteChecker
{
    /**
     * @var array[] The diagnostics of the current run.
     */
    private $found = [];

    public function __construct(
        private Filesystem $filesystem,
        private Entries $entries,
        private Views $views,
        private SettingsImportsHandler $imports,
        private SettingsReferencesHandler $references,
        private SiteSchema $schema,
        private SchemaValidator $validator,
        private BuildDiagnostics $buildDiagnostics,
        private ContainerInterface $container,
        private string $siteRoot
    ) {
    }

    /**
     * @return array `diagnostics` (array[], see Diagnostic), `staged` (bool: the
     *               site was rendered in memory) and `files` (what a build would write, or null).
     */
    public function run(): array
    {
        $this->found = [];

        $config = $this->checkConfig();

        if ($config === null) {
            return $this->result(false, null);
        }

        $entries = [];
        foreach ($this->entries->all() as $entry) {
            $entries[] = $this->checkEntry($entry);
        }

        $this->checkPostLists($config, $entries);
        $this->checkRelations($entries);

        if (Diagnostic::count($this->found)['errors'] > 0) {
            return $this->result(false, null);
        }

        $output = $this->stage();

        if ($output === null) {
            return $this->result(false, null);
        }

        $this->checkImageReferences($entries, $output);

        return $this->result(true, count($output->files()));
    }

    private function result(bool $staged, ?int $files): array
    {
        return ['diagnostics' => $this->found, 'staged' => $staged, 'files' => $files];
    }

    /**
     * @return array|null The parsed config.yml, or null when it can't be read.
     */
    private function checkConfig(): ?array
    {
        if (!$this->filesystem->fileExists('config.yml')) {
            $this->add('error', 'config.missing', 'There is no config.yml here.', 'config.yml', null, 'Run flatblog in the site root, the folder that holds config.yml, pages/ and posts/.');

            return null;
        }

        $text = $this->filesystem->read('config.yml');

        try {
            $config = LegacyYaml::parse($text);
        } catch (ParseException $e) {
            $this->add('error', 'config.yaml', $e->getMessage(), 'config.yml', $this->parsedLine($e), 'Fix the YAML syntax: indentation, and quotes around values that contain ": " or " #".');

            return null;
        }

        foreach ($this->validator->validate($this->schema->configFile(), $config) as $violation) {
            // The image pipeline reports its own config problems while staging.
            if (($violation['path'][0] ?? null) === 'images') {
                continue;
            }

            $fatal = in_array($violation['keyword'], ['required', 'not'], true)
                || in_array($violation['path'][0] ?? null, ['posts', 'markdown'], true) && (count($violation['path']) === 1 || ($violation['path'][1] ?? null) === 'templates');

            $this->add($fatal ? 'error' : 'warning', 'config.schema', $violation['message'] . '.', 'config.yml', $this->lineOf($text, $violation['path']), 'See flatblog schema config for the keys config.yml can have.');
        }

        return is_array($config) ? $config : null;
    }

    /**
     * The views config.yml names for the post lists exist.
     */
    private function checkPostLists(array $config, array $entries)
    {
        $templates = $config['posts']['templates'] ?? null;
        $hasPosts = array_filter($entries, fn ($entry) => $entry['type'] === 'post') !== [];

        if (!is_array($templates)) {
            return;
        }

        $text = $this->filesystem->read('config.yml');

        foreach (['single', 'all-posts', 'single-category', 'all-categories'] as $key) {
            $needed = $hasPosts || in_array($key, ['all-posts', 'all-categories'], true);

            if (!array_key_exists($key, $templates)) {
                if ($needed && in_array($key, ['single', 'single-category'], true)) {
                    $this->add('error', 'config.missing-template', "posts.templates.{$key} is not set, and the site has posts.", 'config.yml', $this->lineOf($text, ['posts', 'templates']), "Add {$key}: <view> under posts.templates. " . $this->viewList());
                }

                continue;
            }

            if ($needed && is_string($templates[$key]) && !$this->views->exists($templates[$key])) {
                $this->add('error', 'config.unknown-template', "posts.templates.{$key} names the view \"{$templates[$key]}\", which doesn't exist.", 'config.yml', $this->lineOf($text, ['posts', 'templates', $key]), $this->viewList());
            }
        }

        $frontpage = $config['pages']['frontpage'] ?? null;
        if (is_string($frontpage)) {
            $destinations = [];
            foreach ($entries as $entry) {
                if ($entry['type'] === 'page') {
                    // PageEntityFactory's rule for the output path.
                    $destinations[] = str_replace('pages/', '', strtolower($entry['path']));
                }
            }

            if (!in_array(strtolower($frontpage), $destinations, true)) {
                $this->add('warning', 'config.unknown-frontpage', "pages.frontpage is \"{$frontpage}\", but no page has that folder, so the build has no front page (build/index.html).", 'config.yml', $this->lineOf($text, ['pages', 'frontpage']), 'Set pages.frontpage to a page folder under pages/, e.g. home for pages/home.');
            }
        }
    }

    /**
     * @return array The entry, plus `raw` (settings after @import, before references, or null)
     *               and `lookup` (site-relative files to search for a line, settings.yml first).
     */
    private function checkEntry(array $entry): array
    {
        $settings = $entry['settings'];
        $text = $this->filesystem->read($settings);
        $entry['lookup'] = array_merge([$settings], $this->importedFiles($entry['path'], $text));
        $entry['raw'] = null;

        try {
            $expanded = $this->imports->handleImports($settings);
        } catch (ImportedFileInSettingsFileNotFound $e) {
            $missing = substr($e->getMessage(), strlen($entry['path']) + 1);
            $this->add('error', 'settings.missing-import', "@import({$missing}) names a file that doesn't exist.", $settings, YamlLines::lineContaining($text, "@import({$missing}"), "Create {$entry['path']}/{$missing}, or remove the @import line.");

            return $entry;
        }

        try {
            $raw = LegacyYaml::parse($expanded);
        } catch (ParseException $e) {
            $line = str_contains($text, '@import(') ? null : $this->parsedLine($e);
            $this->add('error', 'settings.yaml', $e->getMessage(), $settings, $line, 'Fix the YAML syntax: indentation, and quotes around values that contain ": " or " #".');

            return $entry;
        }

        $schema = $entry['type'] === 'post' ? $this->schema->post() : $this->schema->page();
        $before = Diagnostic::count($this->found)['errors'];

        foreach ($this->validator->validate($schema, $raw) as $violation) {
            $this->addViolation($entry, $violation);
        }

        if (!is_array($raw)) {
            return $entry;
        }

        $entry['raw'] = $raw;

        try {
            $resolved = $this->references->handleFileReferences($raw, $entry['path']);
            $this->references->handleDirectoryReferences($resolved, $entry['path']);
        } catch (FileReferencedInSettingsNotFoundException $e) {
            $reference = preg_match('/^Could not find (.*) file referenced in settings/s', $e->getMessage(), $match) ? $match[1] : '';
            [$file, $line] = $this->locateReference($entry, 'file:', $reference);
            $this->add('error', 'settings.missing-file', "file:{$reference} names a file that doesn't exist in {$entry['path']}.", $file, $line, "Create {$entry['path']}/{$reference}, or fix the reference (it is relative to the entry folder).");
        } catch (DirectoryReferenceInSettingsNotFoundException $e) {
            $reference = preg_match('/^Could not find (.*) directory referenced in settings/s', $e->getMessage(), $match) ? $match[1] : '';
            [$file, $line] = $this->locateReference($entry, 'dir:', $reference);
            $this->add('error', 'settings.missing-dir', "dir:{$reference} names a folder that doesn't exist or has no files.", $file, $line, "Create {$entry['path']}/{$reference} with at least one file, or remove the reference.");
        }

        if (Diagnostic::count($this->found)['errors'] > $before) {
            return $entry;
        }

        if ($entry['type'] === 'page' && !$this->views->exists((string) $raw['template'])) {
            [$file, $line] = $this->locate($entry, 'template');
            $this->add('error', 'page.unknown-template', "template \"{$raw['template']}\" is not a view in resources/views.", $file, $line, $this->viewList());
        }

        if ($entry['type'] === 'post' && isset($raw['date'])) {
            try {
                new \DateTimeImmutable($raw['date']);
            } catch (Throwable $e) {
                [$file, $line] = $this->locate($entry, 'date');
                $this->add('error', 'post.invalid-date', "date \"{$raw['date']}\" is not a date PHP can read.", $file, $line, "Write it quoted as YYYY-MM-DD, e.g. date: '2024-05-01', or remove it to use the file's modification time.");
            }
        }

        return $entry;
    }

    private function addViolation(array $entry, array $violation)
    {
        $path = $violation['path'];
        $fatal = in_array($violation['keyword'], ['required', 'not'], true)
            || $path === ['template'] || $path === ['related'] || $path === ['date'] || $path === [];

        if ($violation['keyword'] === 'required') {
            $key = end($path);
            $hint = $entry['type'] === 'post'
                ? "Add {$key}: to this post's settings.yml. Every post needs " . implode(', ', $this->schema->post()['required']) . '.'
                : 'Add template: <view> to this page. ' . $this->viewList();

            $this->add('error', $entry['type'] . '.missing-key', "{$entry['type']} has no {$key}.", $entry['settings'], null, $hint);

            return;
        }

        [$file, $line] = $this->locate($entry, $path);
        $hint = $path === ['date'] ? "Quote the date: date: '2024-05-01'. An unquoted date is read as a number." : "See flatblog schema {$entry['type']}.";
        $this->add($fatal ? 'error' : 'warning', $entry['type'] . '.schema', $violation['message'] . '.', $file, $line, $hint);
    }

    /**
     * Every `related:` slug names an existing post folder; otherwise the
     * template gets null for it.
     */
    private function checkRelations(array $entries)
    {
        $slugs = [];
        foreach ($entries as $entry) {
            if ($entry['type'] === 'post') {
                $slugs[basename($entry['path'])] = true;
            }
        }

        foreach ($entries as $entry) {
            if ($entry['type'] !== 'post' || !is_array($entry['raw']['related'] ?? null)) {
                continue;
            }

            foreach ($entry['raw']['related'] as $slug) {
                if (is_string($slug) && !isset($slugs[$slug])) {
                    [$file, $line] = $this->locate($entry, "- {$slug}");
                    $this->add('warning', 'post.unknown-related', "related names \"{$slug}\", which is not a post folder, so the template gets null for it.", $file, $line ?? $this->locate($entry, 'related')[1], 'Use the folder name of an existing post (flatblog list --posts), or remove it.');
                }
            }
        }
    }

    private function stage(): ?BuildOutput
    {
        clearstatcache();
        $this->buildDiagnostics->reset();

        try {
            $output = $this->container->get(Builder::class)->stage();
        } catch (Throwable $e) {
            $location = $this->buildDiagnostics->locationOf($e->getFile(), $e->getLine());
            [$file, $line] = Diagnostic::split($location);
            $this->add('error', 'build.exception', get_class($e) . ': ' . str_replace($this->siteRoot . '/', '', $e->getMessage()), $file, $line, 'The build stops here. flatblog build shows the same error; fix the file named in the message.', 'site');
            $this->addRenderDiagnostics();

            return null;
        }

        $this->addRenderDiagnostics();

        return $output;
    }

    private function addRenderDiagnostics()
    {
        foreach ($this->buildDiagnostics->entries() as $entry) {
            $event = DiagnosticRaised::fromEntry($entry);
            [$file, $line] = Diagnostic::split($entry['location']);
            $code = $entry['severity'] === E_USER_WARNING ? 'build.warning' : 'php.' . $event->severityName();

            $this->found[] = Diagnostic::make(
                $event->severityName(),
                $code,
                $entry['message'],
                $file,
                $line,
                Diagnostic::hintFor($entry['message'], $entry['site']),
                $entry['site'] ? 'site' : 'engine',
                $entry['count'],
                array_values($entry['pages'])
            );
        }
    }

    /**
     * `/images/x.jpg` in a setting must be an image the build produces, or a
     * file already in build/ (put there by another tool).
     */
    private function checkImageReferences(array $entries, BuildOutput $output)
    {
        foreach ($entries as $entry) {
            if (!is_array($entry['raw'])) {
                continue;
            }

            array_walk_recursive($entry['raw'], function ($value) use ($entry, $output) {
                if (!is_string($value) || !preg_match('#^/?(images/\S+\.(?:jpe?g|png|gif|bmp|svg|webp|avif))$#i', $value, $match)) {
                    return;
                }

                if ($output->has($match[1]) || $this->filesystem->fileExists('build/' . $match[1])) {
                    return;
                }

                [$file, $line] = $this->locate($entry, $value);
                $this->add('warning', 'settings.missing-image', "{$value} is not an image this build produces.", $file, $line, "Put the image in an images/ folder of a page or post, e.g. flatblog add:images {$entry['path']} <file>, or fix the path.");
            });
        }
    }

    /**
     * @param string[]|string $what A key path, or text to find.
     *
     * @return array [site-relative file, line or null]: settings.yml, or an imported file that has it.
     */
    private function locate(array $entry, array|string $what): array
    {
        foreach ($entry['lookup'] as $file) {
            if (!$this->filesystem->fileExists($file)) {
                continue;
            }

            $text = $this->filesystem->read($file);
            $line = is_array($what) ? $this->lineOf($text, $what) : YamlLines::lineContaining($text, $what);

            if ($line !== null) {
                return [$file, $line];
            }
        }

        return [$entry['settings'], null];
    }

    /**
     * The line of a `file:`/`dir:` reference, written with or without a space after the colon.
     */
    private function locateReference(array $entry, string $kind, string $reference): array
    {
        [$file, $line] = $this->locate($entry, $kind . $reference);

        return $line !== null ? [$file, $line] : $this->locate($entry, "{$kind} {$reference}");
    }

    private function lineOf(string $text, array $path): ?int
    {
        while ($path !== []) {
            $line = YamlLines::lineOf($text, $path);
            if ($line !== null) {
                return $line;
            }
            array_pop($path);
        }

        return null;
    }

    /**
     * @return string[] Site-relative files the settings.yml imports.
     */
    private function importedFiles(string $folder, string $text): array
    {
        preg_match_all('/@import\((.*)\)/i', $text, $matches);

        return array_map(fn ($file) => $folder . '/' . $file, $matches[1]);
    }

    private function parsedLine(ParseException $e): ?int
    {
        return $e->getParsedLine() > 0 ? $e->getParsedLine() : null;
    }

    private function viewList(): string
    {
        $views = array_keys($this->views->all());

        return $views === [] ? 'There are no views in resources/views.' : 'Views: ' . implode(', ', $views) . '.';
    }

    private function add(string $severity, string $code, string $message, string $file, ?int $line, string $hint, string $origin = 'site')
    {
        $this->found[] = Diagnostic::make($severity, $code, $message, $file, $line, $hint, $origin);
    }
}
