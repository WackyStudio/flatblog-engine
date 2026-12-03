<?php

use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * `flatblog agents:init` (Wave 9): the site-side agent kit, written through Flysystem.
 */
class AgentsInitTest extends TestCase
{
    const FILES = ['AGENTS.md', 'CLAUDE.md', '.claude/skills/flatblog/SKILL.md'];

    private function templates(): string
    {
        return dirname(__DIR__, 2) . '/resources/agents';
    }

    private function site(array $extra = []): Filesystem
    {
        return $this->createFilesystem(array_merge([
            'config.yml' => implode(PHP_EOL, [
                'site-domain: https://example.test',
                'posts:',
                '  prefix: journal',
                '  templates:',
                '    single: posts.single',
                '    all-posts: posts.all',
                '    single-category: categories.single',
                '    all-categories: categories.all',
                '  paginate-lists-at: 6',
                'pages:',
                '  frontpage: start',
                'images:',
                '  widths: [480]',
            ]),
            'pages' => ['start' => ['settings.yml' => 'template: page']],
            'posts' => ['News' => ['.keep' => '']],
        ], $extra));
    }

    /**
     * @return array [exit code, display]
     */
    private function agentsInit(Filesystem $filesystem, array $options = []): array
    {
        $app = $this->app;
        $app->getContainer()[Filesystem::class] = function () use ($filesystem) {
            return $filesystem;
        };

        require __DIR__ . '/../../src/commands.php';
        $app->setAutoExit(false);

        $tester = new ApplicationTester($app);
        $exitCode = $tester->run(['command' => 'agents:init'] + $options, ['decorated' => false]);

        return [$exitCode, $tester->getDisplay()];
    }

    #[Test]
    public function it_writes_the_agent_kit_with_a_summary_of_the_site()
    {
        $site = $this->site();

        [$exitCode, $display] = $this->agentsInit($site);

        $this->assertSame(0, $exitCode);
        foreach (self::FILES as $path) {
            $this->assertTrue($site->fileExists($path), "{$path} was not written");
            $this->assertStringContainsString('written', $display);
            $this->assertStringNotContainsString('{{site}}', $site->read($path));
        }

        $agents = $site->read('AGENTS.md');
        $this->assertStringContainsString('is published at `/journal/<category>/<post>/`', $agents);
        $this->assertStringContainsString('`categories.single` (`resources/views/categories/single.blade.php`)', $agents);
        $this->assertStringContainsString('shows 6 posts per page', $agents);
        $this->assertStringContainsString('Front page (`/`): `pages/start/`', $agents);
        $this->assertStringContainsString('Image pipeline: on', $agents);
        $this->assertStringContainsString('Folders present: `pages/`, `posts/`.', $agents);
        $this->assertStringContainsString('vendor/wackystudio/flatblog-engine/docs/', $agents);
        $this->assertStringStartsWith("@AGENTS.md\n", $site->read('CLAUDE.md'));
    }

    #[Test]
    public function existing_files_are_kept_unless_forced_and_identical_ones_are_unchanged()
    {
        $site = $this->site(['CLAUDE.md' => "# Our own notes\n"]);

        [, $display] = $this->agentsInit($site, ['--json' => true]);
        $result = json_decode($display, true);

        $this->assertSame(['v' => 1, 'command' => 'agents:init', 'ok' => true], array_slice($result, 0, 3));
        $this->assertSame([
            ['path' => 'AGENTS.md', 'status' => 'written'],
            ['path' => 'CLAUDE.md', 'status' => 'skipped'],
            ['path' => '.claude/skills/flatblog/SKILL.md', 'status' => 'written'],
        ], $result['files']);
        $this->assertStringContainsString('@AGENTS.md', implode(' ', $result['hints']));
        $this->assertSame("# Our own notes\n", $site->read('CLAUDE.md'));

        $this->setUp();
        [, $display] = $this->agentsInit($site, ['--json' => true, '--force' => true]);

        $this->assertSame(['unchanged', 'overwritten', 'unchanged'], array_column(json_decode($display, true)['files'], 'status'));
        $this->assertStringStartsWith('@AGENTS.md', $site->read('CLAUDE.md'));
    }

    #[Test]
    public function a_site_whose_config_does_not_parse_still_gets_its_files()
    {
        $site = $this->createFilesystem(['config.yml' => "posts: [unclosed\n"]);

        [$exitCode] = $this->agentsInit($site);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('`config.yml` could not be read or parsed', $site->read('AGENTS.md'));
    }

    #[Test]
    public function outside_a_site_it_refuses_and_writes_nothing()
    {
        $site = $this->createFilesystem(['README.md' => 'not a site']);

        [$exitCode, $display] = $this->agentsInit($site, ['--json' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertSame('not-a-site', json_decode($display, true)['error']['code']);
        $this->assertFalse(json_decode($display, true)['ok']);
        $this->assertFalse($site->fileExists('AGENTS.md'));
    }

    #[Test]
    public function the_skill_has_frontmatter_that_triggers_on_site_work()
    {
        $skill = file_get_contents($this->templates() . '/skills/flatblog/SKILL.md');

        $this->assertMatchesRegularExpression('/\A---\nname: flatblog\ndescription: (.+)\n---\n/', $skill);
        preg_match('/^description: (.+)$/m', $skill, $match);
        $this->assertLessThanOrEqual(1024, strlen($match[1]));
        foreach (['pages', 'posts', 'settings.yml', 'config.yml', 'templates', 'images'] as $trigger) {
            $this->assertStringContainsString($trigger, $match[1]);
        }
        $this->assertStringContainsString('vendor/wackystudio/flatblog-engine/docs/README.md', $skill);
    }

    #[Test]
    public function templates_name_only_real_docs_and_commands_and_no_site()
    {
        $docs = dirname(__DIR__, 2) . '/docs';

        foreach (glob($this->templates() . '/{,*/,*/*/}*.md', GLOB_BRACE) as $template) {
            $contents = file_get_contents($template);

            preg_match_all('#docs/([a-z0-9-]+\.md)#', $contents, $matches);
            foreach ($matches[1] as $doc) {
                // cli.md and cli-json.md are written by the CLI wave alongside these templates.
                $this->assertTrue(in_array($doc, ['cli.md', 'cli-json.md'], true) || is_file("{$docs}/{$doc}"), basename($template) . " names docs/{$doc}, which does not exist");
            }

            $this->assertDoesNotMatchRegularExpression('#https?://#', $contents, basename($template) . ' must not hold site URLs');
            $this->assertLessThanOrEqual(150, substr_count($contents, "\n"));
        }

        $commands = file_get_contents(dirname(__DIR__, 2) . '/src/commands.php');
        $this->assertStringContainsString("'agents:init [--force] [--json]'", $commands);
    }
}
