<?php

use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\ApplicationTester;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;

class BuildDiagnosticsTest extends TestCase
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
        // Blade includes compiled views by this exact path, so it must be canonical.
        if (!is_dir(__DIR__ . '/../temp/diagnostics')) {
            mkdir(__DIR__ . '/../temp/diagnostics', 0777, true);
        }
        $this->cache = realpath(__DIR__ . '/../temp/diagnostics');
    }

    private function site(array $pages)
    {
        $structure = [
            'config.yml' => implode(PHP_EOL, [
                'site-domain: http://flatblog.test',
                'skip-sitemap: true',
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
        ];

        foreach ($pages as $name => $template) {
            $structure['pages'][$name] = [
                'settings.yml' => "template: {$template}\nheader: Page {$name}",
            ];
        }

        return $this->createFilesystem($structure);
    }

    protected function tearDown(): void
    {
        error_reporting($this->errorReporting);
        parent::tearDown();
    }

    /**
     * @return array [exit code, console output]
     */
    private function build(Filesystem $filesystem, $verbosity = OutputInterface::VERBOSITY_NORMAL, array $options = [])
    {
        $app = $this->app;
        $container = $app->getContainer();
        $container[Filesystem::class] = function () use ($filesystem) {
            return $filesystem;
        };
        $container[BladeInstance::class] = $container->factory(function () {
            return new BladeInstance($this->siteRoot . '/resources/views', $this->cache, new LegacyBladeDirectives());
        });
        $container[BuildDiagnostics::class] = function () {
            return new BuildDiagnostics($this->siteRoot, $this->cache);
        };

        require __DIR__ . '/../../src/commands.php';
        $app->setAutoExit(false);

        $tester = new ApplicationTester($app);
        $exitCode = $tester->run(['command' => 'build'] + $options, ['verbosity' => $verbosity, 'decorated' => false]);

        return [$exitCode, $tester->getDisplay()];
    }

    #[Test]
    public function warnings_are_kept_out_of_the_html_and_summarised_per_template()
    {
        $filesystem = $this->site([
            'p1' => 'warns', 'p2' => 'warns', 'p3' => 'warns', 'p4' => 'warns', 'p5' => 'warns',
            'tidy' => 'clean',
        ]);

        [$exitCode, $display] = $this->build($filesystem);

        $this->assertSame(0, $exitCode);
        $this->assertSame("<h1>Page p1</h1>\n<p></p>\n<p>end</p>\n", $filesystem->read('build/p1/index.html'));
        $this->assertSame("<h1>Page tidy</h1>\n", $filesystem->read('build/tidy/index.html'));

        $this->assertMatchesRegularExpression('/^Build finished · 8 files · \d+\.\d\d s$/m', $display);
        $this->assertStringContainsString(implode("\n", [
            ' s',
            '',
            ' ! 3 site warnings (15 occurrences)',
            '',
            '   Undefined variable $missing   ×5',
            '     resources/views/warns.blade.php',
            '     p1/, p2/, p3/ … +2 more',
            '',
            '   Undefined variable $items   ×5',
            '     resources/views/warns.blade.php',
            '     p1/, p2/, p3/ … +2 more',
            '',
            '   foreach() argument must be of type array|object, null given   ×5',
            '     resources/views/warns.blade.php',
            '     p1/, p2/, p3/ … +2 more',
        ]), $display);
    }

    #[Test]
    public function a_clean_build_prints_no_summary()
    {
        [$exitCode, $display] = $this->build($this->site(['tidy' => 'clean']));

        $this->assertSame(0, $exitCode);
        $this->assertMatchesRegularExpression('/\ABuilding\.\.\.\nBuild finished · 3 files · \d+\.\d\d s\n\z/', $display);
    }

    #[Test]
    public function identical_warnings_are_merged_and_each_page_is_listed_once()
    {
        $diagnostics = new BuildDiagnostics($this->siteRoot, $this->cache);
        $warn = function () {
            for ($i = 0; $i < 2; $i++) {
                trigger_error('Same warning', E_USER_WARNING);
            }
        };

        $diagnostics->during('a/', $warn);
        $diagnostics->during('b/', $warn);

        $entries = $diagnostics->entries();
        $this->assertCount(1, $entries);
        $this->assertSame(4, $entries[0]['count']);
        $this->assertSame(['a/', 'b/'], $entries[0]['pages']);
        $this->assertFalse($entries[0]['site']);
    }

    #[Test]
    public function the_error_handler_does_not_outlive_the_work_and_ignores_silenced_errors()
    {
        $diagnostics = new BuildDiagnostics($this->siteRoot, $this->cache);

        $result = $diagnostics->during('a/', function () {
            @trigger_error('Silenced', E_USER_WARNING);
            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertTrue($diagnostics->isClean());

        $current = set_error_handler(function () {
            return false;
        });
        restore_error_handler();
        $this->assertFalse(is_array($current) && $current[0] === $diagnostics);
    }

    #[Test]
    public function engine_code_outside_the_site_is_located_relative_to_the_engine_root()
    {
        $engineRoot = realpath(__DIR__ . '/../..');
        $diagnostics = new BuildDiagnostics($this->siteRoot, $this->cache, $engineRoot);
        $diagnostics->during('a/', function () {
            trigger_error('Old API', E_USER_DEPRECATED);
        });
        $line = __LINE__ - 2;

        $entry = $diagnostics->entries()[0];
        $this->assertSame("tests/features/BuildDiagnosticsTest.php:{$line}", $entry['location']);
        $this->assertFalse($entry['site']);

        // Without the engine root, a path outside the site stays as PHP gave it.
        $absolute = new BuildDiagnostics($this->siteRoot, $this->cache);
        $absolute->during('a/', function () {
            trigger_error('Old API', E_USER_DEPRECATED);
        });
        $this->assertSame(__FILE__ . ':' . (__LINE__ - 2), $absolute->entries()[0]['location']);
    }

    #[Test]
    public function engine_and_vendor_deprecations_collapse_to_one_line_unless_verbose()
    {
        $diagnostics = new BuildDiagnostics($this->siteRoot, $this->cache);
        $diagnostics->during('a/', function () {
            trigger_error('Old API', E_USER_DEPRECATED);
            trigger_error('Older API', E_USER_DEPRECATED);
        });

        $output = new BufferedOutput();
        (new DiagnosticsSummary())->write($diagnostics, $output);
        $this->assertSame("\n · 2 deprecations in engine/vendor code (run with -v to list)\n", $output->fetch());

        $verbose = new BufferedOutput(OutputInterface::VERBOSITY_VERBOSE);
        (new DiagnosticsSummary())->write($diagnostics, $verbose);
        $display = $verbose->fetch();
        $this->assertStringContainsString(' ! 2 engine/vendor deprecations (2 occurrences)', $display);
        $this->assertStringContainsString('   Old API   ×1', $display);
        $this->assertStringContainsString('BuildDiagnosticsTest.php:', $display);
    }

    #[Test]
    public function strict_fails_on_a_site_warning_and_leaves_build_untouched()
    {
        $filesystem = $this->site(['p1' => 'warns', 'tidy' => 'clean']);
        $filesystem->write('build/p1/index.html', 'live page');

        [$exitCode, $display] = $this->build($filesystem, OutputInterface::VERBOSITY_NORMAL, ['--strict' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString(' ! 3 site warnings (3 occurrences)', $display);
        $this->assertStringContainsString('Strict build failed: 3 site issues. build/ was not changed.', $display);
        $this->assertStringNotContainsString('Build finished', $display);
        $this->assertSame('live page', $filesystem->read('build/p1/index.html'));
        $this->assertFalse($filesystem->has('build/tidy/index.html'));
        $this->assertFalse($filesystem->has('temp/build-manifest.json'));
    }

    #[Test]
    public function strict_publishes_a_build_without_site_warnings()
    {
        $filesystem = $this->site(['tidy' => 'clean']);

        [$exitCode, $display] = $this->build($filesystem, OutputInterface::VERBOSITY_NORMAL, ['--strict' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Build finished · 3 files', $display);
        $this->assertSame("<h1>Page tidy</h1>\n", $filesystem->read('build/tidy/index.html'));
    }

    #[Test]
    public function dry_run_prints_the_plan_and_diagnostics_and_writes_nothing()
    {
        $filesystem = $this->site(['p1' => 'warns', 'tidy' => 'clean']);
        $filesystem->write('build/tidy/index.html', "<h1>Page tidy</h1>\n");

        [$exitCode, $display] = $this->build($filesystem, OutputInterface::VERBOSITY_VERBOSE, ['--dry-run' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Dry run: would write 3, delete 0, leave 1 unchanged. Nothing was written.', $display);
        $this->assertStringContainsString('  write  build/p1/index.html', $display);
        $this->assertStringContainsString(' ! 3 site warnings (3 occurrences)', $display);
        $this->assertFalse($filesystem->has('build/p1/index.html'));
        $this->assertFalse($filesystem->has('temp/build-manifest.json'));
    }
}
