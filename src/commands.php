<?php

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
$app->command('create:page name [--template=] [--parent=]', WackyStudio\Flatblog\Commands\CreatePage::class)->descriptions('Create a new page');
$app->command('create:post category name', WackyStudio\Flatblog\Commands\CreatePost::class)->descriptions('Create a new post');
$app->command('new name', WackyStudio\Flatblog\Commands\NewProject::class)->descriptions('Create a new Flatblog Project');

// Agent-ready commands (docs/cli.md). Each takes --json: one JSON document on stdout (docs/cli-json.md).
$app->command('check [--strict] [--json]', WackyStudio\Flatblog\Commands\Check::class)->descriptions('Validate the site without writing to build/: diagnostics with file:line and a fix hint', [
    '--strict' => 'Also exit 1 on site warnings, notices and deprecations',
    '--json' => 'One JSON document on stdout (docs/cli-json.md)',
]);
