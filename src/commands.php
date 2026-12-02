<?php

$app->command('build [--strict] [--dry-run] [--clean] [--json]', [WackyStudio\Flatblog\Commands\Build::class, 'build'])->descriptions('Build Project', [
    '--strict' => 'Fail (exit 1) without touching build/ if the build reports any site warning',
    '--dry-run' => 'Build in memory, print what would change and the diagnostics, write nothing',
    '--clean' => 'Also delete leftovers in build/ by the old rule (everything except js, css, fonts, svg, webmanifest)',
    '--json' => 'Print the build as NDJSON events on stdout (docs/protocol.md), no human output',
]);
$app->command('create:page name [--template=] [--parent=]', WackyStudio\Flatblog\Commands\CreatePage::class)->descriptions('Create a new page');
$app->command('create:post category name', WackyStudio\Flatblog\Commands\CreatePost::class)->descriptions('Create a new post');
$app->command('new name', WackyStudio\Flatblog\Commands\NewProject::class)->descriptions('Create a new Flatblog Project');
