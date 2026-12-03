<?php
namespace WackyStudio\Flatblog\Commands;

use Illuminate\Support\Str;
use League\Flysystem\Filesystem;
use League\Flysystem\UnableToWriteFile;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Cli\AfterChange;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\PathGuard;
use WackyStudio\Flatblog\Cli\Reply;
use WackyStudio\Flatblog\Makers\PostMaker;

/**
 * `flatblog create:post <category> <name>`: a post with every required key,
 * which passes `check` as it is. Its image settings hold placeholders until
 * `flatblog add:images` fills them.
 */
class CreatePost
{
    public function __invoke($name, $category, OutputInterface $output, PostMaker $postMaker, Filesystem $filesystem, PathGuard $guard, AfterChange $after, $title = null, $summary = null, $date = null, $featured = false, $json = false)
    {
        $reply = new Reply($output, 'create:post', (bool) $json);

        return $reply->guard(function () use ($reply, $output, $postMaker, $filesystem, $guard, $after, $name, $category, $title, $summary, $date, $featured) {
            if (!$filesystem->directoryExists('posts')) {
                throw new CliError('no-posts-folder', 'There is no posts/ folder here.', 'Run flatblog in the site root, or create posts/ first.');
            }

            if (Str::slug((string) $name) === '' || Str::slug((string) $category) === '') {
                throw new CliError('invalid-name', 'The category and the name need letters or digits to make folder names from.', 'E.g. flatblog create:post News "Launch day".');
            }

            $parsed = $date === null ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($date !== null && ($parsed === false || $parsed->format('Y-m-d') !== $date)) {
                throw new CliError('invalid-date', "--date={$date} is not a date as YYYY-MM-DD.", 'E.g. --date=2024-05-01.');
            }

            $fields = array_filter(['title' => $title, 'summary' => $summary, 'date' => $date], fn ($value) => $value !== null);
            $fields['featured_post'] = (bool) $featured;

            try {
                $guard->relative($postMaker->pathFor($name, $category));
                $path = $postMaker->makeNewPostNamed($name, $category, $fields);
            } catch (UnableToWriteFile $e) {
                throw new CliError('exists', 'That post exists already.', 'Choose another name, or edit the existing post.');
            }

            $changes = [
                ['action' => 'create', 'path' => "{$path}/settings.yml"],
                ['action' => 'create', 'path' => "{$path}/content.md"],
            ];

            $reply->line("Created Post: {$name}");

            return $after->finish($reply, $output, $changes, [], ['entry' => ['type' => 'post', 'source' => $path, 'category' => basename(dirname($path))]]);
        });
    }
}
