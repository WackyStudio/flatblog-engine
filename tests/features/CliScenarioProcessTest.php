<?php

use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Tests\Doubles\SiteCopy;

/**
 * The agent workflow from the Wave 9 brief, with the real `flatblog` script in
 * its own processes, on a copy of the fixture site that is its own git
 * repository: create a post and a page, add an image, remove every post (dry
 * run, then --yes), and the site still checks and builds cleanly.
 */
class CliScenarioProcessTest extends PHPUnit\Framework\TestCase
{
    /**
     * @return array [exit code, stdout, stderr]
     */
    private function process(string $cwd, array $command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    private function flatblog(string $site, array $arguments): array
    {
        return $this->process($site, array_merge([PHP_BINARY, '-d', 'date.timezone=UTC', '-d', 'display_errors=1', realpath(__DIR__ . '/../../flatblog')], $arguments));
    }

    /**
     * @return array [exit code, the JSON document]
     */
    private function json(string $site, array $arguments): array
    {
        [$exit, $stdout, $stderr] = $this->flatblog($site, array_merge($arguments, ['--json']));
        $lines = explode("\n", rtrim($stdout, "\n"));
        $this->assertCount(1, $lines, "stdout is one JSON line: {$stdout}{$stderr}");
        $document = json_decode($lines[0], true);
        $this->assertSame([1, $arguments[0]], [$document['v'] ?? null, $document['command'] ?? null], $stdout);

        return [$exit, $document];
    }

    private function git(string $site, array $arguments): bool
    {
        [$exit] = $this->process($site, array_merge(['git', '-c', 'user.name=Flatblog Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false'], $arguments));

        return $exit === 0;
    }

    #[Test]
    public function an_agent_can_create_add_images_and_remove_every_post_and_the_site_still_builds()
    {
        $site = SiteCopy::make('scenario');
        $hasGit = $this->git($site, ['init', '-q']) && $this->git($site, ['add', '-A']) && $this->git($site, ['commit', '-qm', 'site']);

        [$exit, $post] = $this->json($site, ['create:post', 'News', 'Agent post', '--summary=Written by an agent']);
        $this->assertSame([0, true, 0, []], [$exit, $post['ok'], $post['check']['errors'], $post['check']['diagnostics']]);
        if ($hasGit) {
            $this->assertContains('?? posts/News/agent-post/', $post['git']);
        }

        [$exit, $page] = $this->json($site, ['create:page', 'Agent page']);
        $this->assertSame([0, true, []], [$exit, $page['ok'], $page['check']['diagnostics']]);

        $image = __DIR__ . '/../temp/cli/scenario-hero.png';
        file_put_contents($image, base64_decode(CliCommandsTest::PNG));
        [$exit, $images] = $this->json($site, ['add:images', 'posts/News/agent-post', realpath($image)]);
        $this->assertSame([0, true, '/images/scenario-hero.png', []], [$exit, $images['ok'], $images['images'][0]['url'], $images['check']['diagnostics']]);

        $before = SiteCopy::hashes($site, ['temp', '.git']);
        [$exit, $dry] = $this->json($site, ['delete', 'posts/*/*']);
        $this->assertSame([0, true, 9], [$exit, $dry['dryRun'], count($dry['entries'])]);
        $this->assertSame($before, SiteCopy::hashes($site, ['temp', '.git']), 'the dry run changed nothing');

        [$exit, $deleted] = $this->json($site, ['delete', 'posts/*/*', '--yes']);
        $this->assertSame([0, true, false], [$exit, $deleted['ok'], $deleted['dryRun']]);
        $this->assertSame([], array_values(array_diff(scandir("{$site}/posts"), ['.', '..'])));
        if ($hasGit) {
            $this->assertContains(' D posts/News/launch-day/settings.yml', $deleted['git']);
            $this->assertContains(' D "posts/æbler og øl/høst/settings.yml"', $deleted['git'], 'git keeps æ, ø, å readable');
        }

        [$exit, $check] = $this->json($site, ['check']);
        $this->assertSame([0, true, 0, []], [$exit, $check['ok'], $check['errors'], $check['diagnostics']]);

        [$exit, $stdout] = $this->flatblog($site, ['build', '--json']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('"event":"BuildFinished"', $stdout);
        $this->assertFileExists("{$site}/build/agent-page/index.html");
        $this->assertFileDoesNotExist("{$site}/build/images/scenario-hero.png", 'it went with its post');
        $this->assertFileExists("{$site}/build/images/team.png", 'page images stay');
        $this->assertFileDoesNotExist("{$site}/build/blog/news/agent-post/index.html");
    }

    #[Test]
    public function list_names_exactly_the_pages_a_build_renders()
    {
        $site = SiteCopy::make('list-vs-build');

        [, $list] = $this->json($site, ['list']);
        [$exit, $stdout] = $this->flatblog($site, ['build', '--dry-run', '--json']);
        $this->assertSame(0, $exit);

        $rendered = [];
        foreach (explode("\n", rtrim($stdout, "\n")) as $line) {
            $event = json_decode($line, true);
            if ($event['event'] === 'PageRendered') {
                $rendered[] = 'build/' . $event['path'];
            }
        }

        $listed = array_merge(array_column($list['pages'], 'output'), array_column($list['posts'], 'output'), array_column($list['categories'], 'output'));
        sort($rendered);
        sort($listed);
        // Lists (post pages and the category index) are rendered but not entries.
        $this->assertSame([], array_values(array_diff($listed, $rendered)));
        $this->assertSame(['build/blog/categories/index.html', 'build/blog/index.html', 'build/blog/page/2/index.html', 'build/blog/page/3/index.html'], array_values(array_diff($rendered, $listed)));
    }

    #[Test]
    public function a_bare_flatblog_still_lists_the_commands()
    {
        [$exit, $stdout] = $this->flatblog(sys_get_temp_dir(), []);

        $this->assertSame(0, $exit);
        foreach (['build', 'check', 'list', 'explain', 'schema', 'create:page', 'create:post', 'delete', 'add:images', 'commands'] as $command) {
            $this->assertMatchesRegularExpression('/^  ' . preg_quote($command, '/') . '\s/m', $stdout, $command);
        }
    }
}
