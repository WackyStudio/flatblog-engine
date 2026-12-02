<?php

use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\ApplicationTester;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Events\BuildEvent;
use WackyStudio\Flatblog\Events\BuildFinished;
use WackyStudio\Flatblog\Events\EventDispatcher;
use WackyStudio\Flatblog\Events\FileWritten;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;

/**
 * `flatblog build --json` and the events behind it, run in-process on an in-memory site.
 */
class BuildEventStreamTest extends TestCase
{
    private $siteRoot;
    private $cache;
    private $errorReporting;

    protected function setUp(): void
    {
        parent::setUp();

        // PHPUnit lowers error_reporting while a test runs; a real build reports everything.
        $this->errorReporting = error_reporting(E_ALL);
        $this->siteRoot = realpath(__DIR__ . '/../helpers/diagnostics-site');
        if (!is_dir(__DIR__ . '/../temp/diagnostics')) {
            mkdir(__DIR__ . '/../temp/diagnostics', 0777, true);
        }
        $this->cache = realpath(__DIR__ . '/../temp/diagnostics');
    }

    protected function tearDown(): void
    {
        error_reporting($this->errorReporting);
        parent::tearDown();
    }

    private function site(array $pages)
    {
        $structure = [
            'config.yml' => implode(PHP_EOL, [
                'site-domain: http://flatblog.test',
                'pages:',
                '   frontpage: home',
                'posts:',
                '   prefix: blog',
                '   templates:',
                '       single: empty',
                '       all-posts: empty',
                '       single-category: empty',
                '       all-categories: empty',
                '   paginate-lists-at: 5',
            ]),
            'pages' => [],
            'posts' => [
                'News' => [
                    'launch' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Launch', 'summary: s', 'image: x.png', 'content: Hello', 'date: "2020-01-01"',
                            'alt: a', 'featured_post: false', 'seo_title: t', 'seo_description: d', 'seo_keywords: k',
                            'fb_url: f', 'header_image: h', 'thumbnail: t', 'header: Launch',
                        ]),
                        'images' => ['launch.png' => 'png'],
                    ],
                ],
            ],
            'media' => ['logo.svg' => '<svg/>'],
        ];

        foreach ($pages as $name => $template) {
            $structure['pages'][$name] = [
                'settings.yml' => "template: {$template}\nheader: Page {$name}",
            ];
        }

        return $this->createFilesystem($structure);
    }

    private function useSite(Filesystem $filesystem)
    {
        $container = $this->app->getContainer();
        $container[Filesystem::class] = function () use ($filesystem) {
            return $filesystem;
        };
        $container[BladeInstance::class] = $container->factory(function () {
            return new BladeInstance($this->siteRoot . '/resources/views', $this->cache, new LegacyBladeDirectives());
        });
        $container[BuildDiagnostics::class] = function () {
            return new BuildDiagnostics($this->siteRoot, $this->cache);
        };
    }

    /**
     * @return array [exit code, stdout, stderr]
     */
    private function build(Filesystem $filesystem, array $options = [], $verbosity = OutputInterface::VERBOSITY_NORMAL)
    {
        $this->useSite($filesystem);
        $app = $this->app;
        require __DIR__ . '/../../src/commands.php';
        $app->setAutoExit(false);
        $app->setCatchExceptions(true);

        $tester = new ApplicationTester($app);
        $exitCode = $tester->run(['command' => 'build'] + $options, [
            'verbosity' => $verbosity,
            'decorated' => false,
            'capture_stderr_separately' => true,
        ]);

        return [$exitCode, $tester->getDisplay(), $tester->getErrorOutput()];
    }

    /**
     * Every stdout line must be a JSON object with v and event.
     *
     * @return array[]
     */
    private function events($stdout)
    {
        $this->assertStringEndsWith("\n", $stdout);
        $events = [];

        foreach (explode("\n", rtrim($stdout, "\n")) as $line) {
            $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $this->assertIsArray($event);
            $this->assertSame(1, $event['v']);
            $this->assertIsString($event['event']);
            $events[] = $event;
        }

        return $events;
    }

    private function names(array $events)
    {
        return array_column($events, 'event');
    }

    /**
     * @return array<string, string> path => contents
     */
    private function buildFiles(Filesystem $filesystem)
    {
        $files = [];
        foreach ($filesystem->listContents('build', true) as $item) {
            if ($item->isFile()) {
                $files[$item->path()] = $filesystem->read($item->path());
            }
        }
        ksort($files);

        return $files;
    }

    #[Test]
    public function the_json_stream_is_ndjson_from_build_started_to_build_finished()
    {
        $filesystem = $this->site(['home' => 'clean', 'p1' => 'warns']);

        [$exitCode, $stdout, $stderr] = $this->build($filesystem, ['--json' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertSame('', $stderr);
        $events = $this->events($stdout);
        $names = $this->names($events);

        $this->assertSame('BuildStarted', $names[0]);
        $this->assertSame('BuildFinished', end($names));
        $this->assertSame(1, array_count_values($names)['BuildStarted']);
        $this->assertSame(1, array_count_values($names)['BuildFinished']);
        $this->assertArrayNotHasKey('BuildFailed', array_count_values($names));

        $first = function ($name) use ($names) {
            return array_search($name, $names, true);
        };
        $last = function ($name) use ($names) {
            return max(array_keys($names, $name, true));
        };
        // Discovery and rendering happen in memory, before anything is reported about build/.
        $this->assertLessThan($first('FileWritten'), $last('PageRendered'));
        $this->assertLessThan($first('FileWritten'), $last('ImageProcessed'));
        $this->assertLessThan($first('FileWritten'), $last('DiagnosticRaised'));
        $this->assertLessThan($first('PageRendered'), $first('EntityDiscovered'));

        $byName = function ($name) use ($events) {
            return array_values(array_filter($events, function ($event) use ($name) {
                return $event['event'] === $name;
            }));
        };

        $this->assertSame(['strict' => false, 'dryRun' => false, 'clean' => false], array_diff_key($events[0], ['v' => 1, 'event' => 1]));
        $this->assertContains(['v' => 1, 'event' => 'EntityDiscovered', 'type' => 'page', 'source' => 'pages/home', 'url' => '/'], $events);
        $this->assertContains(['v' => 1, 'event' => 'EntityDiscovered', 'type' => 'post', 'source' => 'posts/News/launch', 'url' => '/blog/news/launch/'], $events);
        $this->assertContains(['v' => 1, 'event' => 'PageRendered', 'url' => '/p1/', 'path' => 'p1/index.html', 'template' => 'warns'], $events);
        $this->assertContains(['v' => 1, 'event' => 'ImageProcessed', 'source' => 'posts/News/launch/images/launch.png', 'path' => 'images/launch.png'], $events);
        $this->assertCount(3, $byName('EntityDiscovered'));

        $diagnostics = $byName('DiagnosticRaised');
        $this->assertCount(3, $diagnostics);
        $this->assertSame(['v', 'event', 'severity', 'message', 'location', 'origin', 'count', 'pages'], array_keys($diagnostics[0]));
        $this->assertSame(['warning', 'resources/views/warns.blade.php', 'site', 1, ['p1/']], [
            $diagnostics[0]['severity'], $diagnostics[0]['location'], $diagnostics[0]['origin'], $diagnostics[0]['count'], $diagnostics[0]['pages'],
        ]);

        $written = array_column($byName('FileWritten'), 'path');
        sort($written);
        $this->assertSame(array_map(function ($path) {
            return substr($path, strlen('build/'));
        }, array_keys($this->buildFiles($filesystem))), $written);

        $finished = end($events);
        $this->assertSame(['v', 'event', 'dryRun', 'files', 'written', 'unchanged', 'deleted', 'diagnostics', 'timings'], array_keys($finished));
        $this->assertSame(count($written), $finished['files']);
        $this->assertSame(count($written), $finished['written']);
        $this->assertSame(['site' => 3, 'engine' => 0], $finished['diagnostics']);
        $this->assertSame(['stageMs', 'publishMs', 'totalMs'], array_keys($finished['timings']));
    }

    #[Test]
    public function a_second_build_reports_unchanged_and_deleted_files()
    {
        $filesystem = $this->site(['home' => 'clean', 'p1' => 'clean']);
        $this->build($filesystem, ['--json' => true]);

        $filesystem->deleteDirectory('pages/p1');
        $filesystem->write('pages/home/settings.yml', "template: clean\nheader: Changed");
        $this->setUp();
        [$exitCode, $stdout] = $this->build($filesystem, ['--json' => true]);

        $this->assertSame(0, $exitCode);
        $events = $this->events($stdout);
        $paths = function ($name) use ($events) {
            return array_column(array_filter($events, function ($event) use ($name) {
                return $event['event'] === $name;
            }), 'path');
        };

        // The sitemap lists the removed page, so it changes too.
        $this->assertSame(['index.html', 'sitemap.txt'], $paths('FileWritten'));
        $this->assertSame(['p1/index.html'], $paths('FileDeleted'));
        $this->assertContains('media/logo.svg', $paths('FileUnchanged'));
    }

    #[Test]
    public function json_mode_prints_only_events_even_when_quiet_or_verbose()
    {
        foreach ([OutputInterface::VERBOSITY_QUIET, OutputInterface::VERBOSITY_VERBOSE] as $verbosity) {
            $this->setUp();
            [$exitCode, $stdout, $stderr] = $this->build($this->site(['home' => 'clean']), ['--json' => true], $verbosity);

            $this->assertSame(0, $exitCode);
            $this->assertSame('', $stderr);
            $names = $this->names($this->events($stdout));
            $this->assertSame('BuildStarted', $names[0]);
            $this->assertSame('BuildFinished', end($names));
        }
    }

    #[Test]
    public function a_strict_failure_ends_the_stream_with_build_failed_and_exit_1()
    {
        $filesystem = $this->site(['home' => 'clean', 'p1' => 'warns']);

        [$exitCode, $stdout] = $this->build($filesystem, ['--json' => true, '--strict' => true]);

        $this->assertSame(1, $exitCode);
        $events = $this->events($stdout);
        $names = $this->names($events);
        $this->assertSame('BuildStarted', $names[0]);
        $this->assertSame(['v' => 1, 'event' => 'BuildFailed', 'reason' => 'strict', 'message' => 'Strict build failed: 3 site issues. build/ was not changed.', 'siteIssues' => 3], end($events));
        $this->assertNotContains('FileWritten', $names);
        $this->assertNotContains('BuildFinished', $names);
        $this->assertFalse($filesystem->has('build/p1/index.html'));
    }

    #[Test]
    public function an_exception_ends_the_stream_with_build_failed_and_keeps_the_console_error_on_stderr()
    {
        $filesystem = $this->site(['home' => 'clean', 'broken' => 'no-such-view']);

        [$exitCode, $stdout, $stderr] = $this->build($filesystem, ['--json' => true]);

        $this->assertSame(1, $exitCode);
        $events = $this->events($stdout);
        $failed = end($events);
        $this->assertSame('BuildFailed', $failed['event']);
        $this->assertSame('exception', $failed['reason']);
        $this->assertSame('InvalidArgumentException', $failed['exception']);
        $this->assertStringContainsString('no-such-view', $failed['message']);
        $this->assertNotContains('BuildFinished', $this->names($events));
        $this->assertStringContainsString('no-such-view', $stderr);
        $this->assertFalse($filesystem->has('build/index.html'));
    }

    #[Test]
    public function a_dry_run_streams_no_file_events_and_reports_what_would_change()
    {
        $filesystem = $this->site(['home' => 'clean']);

        [$exitCode, $stdout] = $this->build($filesystem, ['--json' => true, '--dry-run' => true]);

        $this->assertSame(0, $exitCode);
        $events = $this->events($stdout);
        $names = $this->names($events);
        $this->assertSame([], array_intersect($names, ['FileWritten', 'FileUnchanged', 'FileDeleted']));
        $finished = end($events);
        $this->assertTrue($finished['dryRun']);
        $this->assertGreaterThan(0, $finished['written']);
        $this->assertFalse($filesystem->has('build/index.html'));
    }

    #[Test]
    public function json_and_human_builds_produce_the_same_build_output()
    {
        $json = $this->site(['home' => 'clean', 'p1' => 'warns']);
        $this->build($json, ['--json' => true]);

        $this->setUp();
        $human = $this->site(['home' => 'clean', 'p1' => 'warns']);
        [, $display] = $this->build($human);

        $this->assertStringStartsWith('Building...', $display);
        $this->assertNotSame([], $this->buildFiles($json));
        $this->assertSame($this->buildFiles($human), $this->buildFiles($json));
        $this->assertSame($json->read(BuildFileWriter::MANIFEST), $human->read(BuildFileWriter::MANIFEST));
    }

    #[Test]
    public function the_runner_reports_timings_from_its_clock()
    {
        $filesystem = $this->site(['home' => 'clean']);
        $this->useSite($filesystem);
        $container = $this->app->getContainer();

        $ticks = [10.0, 10.5, 10.75];
        $clock = function () use (&$ticks) {
            return array_shift($ticks);
        };
        $provider = new ListenerProvider();
        $seen = [];
        $provider->listen(BuildEvent::class, function ($event) use (&$seen) {
            $seen[] = $event;
        });
        $events = new EventDispatcher($provider);
        $writer = new BuildFileWriter($filesystem, $events);
        $runner = new BuildRunner(new Builder($writer, $container), $writer, $container[BuildDiagnostics::class], $events, $clock);

        $this->assertSame(0, $runner->run());

        $finished = end($seen);
        $this->assertInstanceOf(BuildFinished::class, $finished);
        $this->assertSame(0.5, $finished->stageSeconds);
        $this->assertSame(0.25, $finished->publishSeconds);
        $this->assertSame(0.75, $finished->totalSeconds);
        $this->assertNotEmpty(array_filter($seen, function ($event) {
            return $event instanceof FileWritten;
        }));
    }
}
