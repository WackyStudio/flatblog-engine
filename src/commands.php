<?php

$app->command('agents:init [--force] [--json]', WackyStudio\Flatblog\Commands\AgentsInit::class)->descriptions('Write AGENTS.md, CLAUDE.md and a Claude Code skill for coding agents into the site', [
    '--force' => 'Replace files that already exist (they are kept otherwise)',
    '--json' => 'One JSON document on stdout',
]);
$app->command('build [--strict] [--dry-run] [--clean] [--json] [--changed] [--vite=] [paths]*', [WackyStudio\Flatblog\Commands\Build::class, 'build'])->descriptions('Build Project', [
    '--strict' => 'Fail (exit 1) without touching build/ if the build reports any site warning',
    '--dry-run' => 'Build in memory, print what would change and the diagnostics, write nothing',
    '--clean' => 'Also delete leftovers in build/ by the old rule (everything except js, css, fonts, svg, webmanifest)',
    '--json' => 'Print the build as NDJSON events on stdout (docs/protocol.md), no human output',
    '--changed' => 'The given paths changed (for external watchers); today this is a full build',
    '--vite' => '"build" (the default): @vite() uses Vite\'s manifest. "dev": it uses the dev server named in the hot file, if there is one',
    'paths' => 'With --changed: the changed paths, site-relative or absolute',
]);
$app->command('watch [--stdio] [--vite=]', [WackyStudio\Flatblog\Commands\Watch::class, 'watch'])->descriptions('Build on request from NDJSON messages on stdin (docs/protocol.md)', [
    '--stdio' => 'Read messages on stdin, write build events on stdout',
    '--vite' => '"build" (the default) or "dev", as for build. The Vite plugin passes "dev"',
]);
$app->command('create:page name [--template=] [--parent=] [--title=] [--json]', WackyStudio\Flatblog\Commands\CreatePage::class)->descriptions('Create a page that passes check: settings.yml (template, title, content) and content.md; then check and git status', [
    'name' => 'The page name; its slug is the folder name',
    '--template' => 'The view (default: the parent page\'s template, else the one most pages use)',
    '--parent' => 'Folder name of the page to nest it under',
    '--title' => 'The title (default: the name)',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
$app->command('create:post category name [--title=] [--summary=] [--date=] [--featured] [--json]', WackyStudio\Flatblog\Commands\CreatePost::class)->descriptions('Create a post with every required key; then check and git status', [
    'category' => 'An existing category folder (matched by name or slug) or a new one',
    'name' => 'The post name; its slug is the folder name',
    '--title' => 'The title (default: the name)',
    '--summary' => 'The summary',
    '--date' => 'YYYY-MM-DD (default: today)',
    '--featured' => 'featured_post: true',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
$app->command('new name', WackyStudio\Flatblog\Commands\NewProject::class)->descriptions('Create a new Flatblog Project');

// Agent-ready commands (docs/cli.md). Each takes --json: one JSON document on stdout (docs/cli-json.md).
$app->command('check [--strict] [--json]', WackyStudio\Flatblog\Commands\Check::class)->descriptions('Validate the site without writing to build/: diagnostics with file:line and a fix hint', [
    '--strict' => 'Also exit 1 on site warnings, notices and deprecations',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
$app->command('list [--pages] [--posts] [--category=] [--json]', WackyStudio\Flatblog\Commands\ListEntries::class)->descriptions('List pages, posts and categories: source → URL → output file', [
    '--pages' => 'Only pages',
    '--posts' => 'Only posts and categories',
    '--category' => 'Only the posts of this category (its folder name or slug)',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
$app->command('explain path [--json]', WackyStudio\Flatblog\Commands\Explain::class)->descriptions('Show which outputs a source file affects (or, for a build/ path, which sources make it)', [
    'path' => 'Site-relative: a settings.yml, content file, image, view, config.yml, media file or build/ path',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
$app->command('schema [name] [--json]', WackyStudio\Flatblog\Commands\Schema::class)->descriptions('Print JSON Schema for config.yml and settings.yml', [
    'name' => 'config, page or post: print that schema alone (for editors); without it, all three in one JSON document',
    '--json' => 'Accepted for symmetry; the output is always JSON',
]);
$app->command('delete paths* [--yes] [--json]', WackyStudio\Flatblog\Commands\Delete::class)->descriptions('Remove pages or posts (whole entry folders). A dry run unless --yes; then check and git status', [
    'paths' => 'Entry folders or quoted globs, e.g. pages/about, \'posts/News/*\', \'posts/*/*\' (every post)',
    '--yes' => 'Really delete',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
$app->command('add:images entry files* [--set=]* [--markdown] [--yes] [--json]', WackyStudio\Flatblog\Commands\AddImages::class)->descriptions('Copy images into a page\'s or post\'s images/ and reference them; then check and git status', [
    'entry' => 'The page or post folder, e.g. posts/News/launch-day',
    'files' => 'Image files, anywhere on disk',
    '--set' => 'Set a top-level setting to an image URL: --set=image (first image) or --set=thumbnail=thumb.jpg',
    '--markdown' => 'Append ![](url) for each image to the content file (content: file:….md)',
    '--yes' => 'Replace existing images with different content (otherwise a dry run)',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
// `list` is ours, so Symfony's command list moves to `commands` and stays what a bare `flatblog` shows.
$app->addCommand((new Symfony\Component\Console\Command\ListCommand())->setName('commands'));
$app->setDefaultCommand('commands');
