<?php
namespace WackyStudio\Flatblog\Commands;

use League\Flysystem\Filesystem;
use League\Flysystem\UnableToWriteFile;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Cli\AfterChange;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\Entries;
use WackyStudio\Flatblog\Cli\PathGuard;
use WackyStudio\Flatblog\Cli\Reply;
use WackyStudio\Flatblog\Cli\Views;
use WackyStudio\Flatblog\Exceptions\CannotFindPagesException;
use WackyStudio\Flatblog\Exceptions\ReferencedParentPageCannotBeFoundException;
use WackyStudio\Flatblog\Makers\PageMaker;
use WackyStudio\Flatblog\Settings\LegacyYaml;

/**
 * `flatblog create:page <name>`: a page that passes `check` as it is.
 *
 * Without --template it uses the parent page's template (with --parent), or
 * the template most pages use, so the new page renders like its siblings.
 */
class CreatePage
{
    public function __invoke($name, $parent, $template, OutputInterface $output, PageMaker $pageMaker, Filesystem $filesystem, PathGuard $guard, Entries $entries, Views $views, AfterChange $after, $title = null, $json = false)
    {
        $reply = new Reply($output, 'create:page', (bool) $json);

        return $reply->guard(function () use ($reply, $output, $pageMaker, $filesystem, $guard, $entries, $views, $after, $name, $parent, $template, $title) {
            if (!$filesystem->directoryExists('pages')) {
                throw new CliError('no-pages-folder', 'There is no pages/ folder here.', 'Run flatblog in the site root.');
            }
            if (\Illuminate\Support\Str::slug((string) $name) === '') {
                throw new CliError('invalid-name', "\"{$name}\" has no letters or digits to make a folder name from.", 'Use a name like "About us".');
            }

            $template = $template ?? $this->defaultTemplate($filesystem, $entries, $views, $parent);

            if (!$views->exists($template)) {
                throw new CliError('unknown-template', "\"{$template}\" is not a view in resources/views.", 'Views: ' . implode(', ', array_keys($views->all())) . '.');
            }

            try {
                $guard->relative($pageMaker->pathFor($name, $parent));
                $path = $pageMaker->makePageWithName($name, $parent, $template, $title);
            } catch (CannotFindPagesException | ReferencedParentPageCannotBeFoundException $e) {
                throw new CliError('unknown-parent', $e->getMessage(), 'Give the folder name of an existing page, e.g. --parent=about.');
            } catch (UnableToWriteFile $e) {
                throw new CliError('exists', 'That page exists already.', 'Choose another name, or edit the existing page.');
            }

            $changes = [
                ['action' => 'create', 'path' => "{$path}/settings.yml"],
                ['action' => 'create', 'path' => "{$path}/content.md"],
            ];

            $reply->line("Created Page: {$name}");

            return $after->finish($reply, $output, $changes, [], ['entry' => ['type' => 'page', 'source' => $path, 'template' => $template]]);
        });
    }

    private function defaultTemplate(Filesystem $filesystem, Entries $entries, Views $views, $parent): string
    {
        $templates = [];

        foreach ($entries->all() as $entry) {
            if ($entry['type'] !== 'page') {
                continue;
            }

            try {
                $settings = LegacyYaml::parse(preg_replace('/^@import\(.*\)$/mi', '', $filesystem->read($entry['settings'])));
            } catch (\Throwable $e) {
                continue;
            }

            $used = is_array($settings) && is_scalar($settings['template'] ?? null) ? (string) $settings['template'] : null;

            if ($used === null) {
                continue;
            }

            if ($parent !== null && basename($entry['path']) === $parent && $views->exists($used)) {
                $parentTemplate = $used;
            }

            $templates[$used] = ($templates[$used] ?? 0) + 1;
        }

        if (isset($parentTemplate)) {
            return $parentTemplate;
        }

        // The most used template wins; ties go to the name that sorts first.
        uksort($templates, function ($a, $b) use ($templates) {
            return [$templates[$b], $a] <=> [$templates[$a], $b];
        });

        foreach (array_keys($templates) as $used) {
            if ($views->exists($used)) {
                return $used;
            }
        }

        if ($views->exists('page')) {
            return 'page';
        }

        throw new CliError('template-required', 'There is no page to copy a template from.', 'Pass --template=<view>. Views: ' . implode(', ', array_keys($views->all())) . '.');
    }
}
