<?php
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Core\ApplicationFactory;
use WackyStudio\Flatblog\Core\Container;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Output\SourceFile;
use WackyStudio\Flatblog\Reporting\Reporters;
use WackyStudio\Flatblog\Watch\WatchLoop;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\StreamOutput;

/**
 * One process, many builds (Wave 4b's watch mode keeps the process alive).
 * Each build must give exactly what a fresh process gives, see templates and
 * content as they are now, and leave nothing behind for the next build.
 */
class RebuildInOneProcessTest extends PHPUnit\Framework\TestCase
{
    /**
     * @var string A copy of tests/fixtures/site on the local disk.
     */
    private $site;

    private $errorReporting;

    protected function setUp(): void
    {
        parent::setUp();

        // PHPUnit lowers error_reporting while a test runs; a real build reports everything.
        $this->errorReporting = error_reporting(E_ALL);

        $this->site = sys_get_temp_dir() . '/flatblog-rebuild-' . bin2hex(random_bytes(4));
        $this->copy(__DIR__ . '/../fixtures/site', $this->site);
        mkdir($this->site . '/temp');

        // ParsedownExtra raises a warning on the fixture, which proves that
        // diagnostics don't leak between builds. CommonMark (the default) raises none.
        file_put_contents($this->site . '/config.yml', "\nmarkdown: parsedown\n", FILE_APPEND);
    }

    protected function tearDown(): void
    {
        $this->remove($this->site);
        error_reporting($this->errorReporting);

        parent::tearDown();
    }

    #[Test]
    public function building_repeatedly_in_one_process_gives_identical_output_and_diagnostics()
    {
        $container = $this->container();

        $container[BuildRunner::class]->run();
        $first = $this->buildFolder();
        $firstDiagnostics = $this->counts($container[BuildDiagnostics::class]->entries());

        $this->assertNotEmpty($firstDiagnostics, 'The fixture raises a ParsedownExtra warning, so a leak would show');

        for ($build = 2; $build <= 3; $build++) {
            $this->assertSame(0, $container[BuildRunner::class]->run());
            $this->assertSame($first, $this->buildFolder(), "build {$build}");

            // Counted once per build, not added up. Deprecations PHP raises while
            // loading a vendor class can only appear in the process's first build.
            $diagnostics = $this->counts($container[BuildDiagnostics::class]->entries());
            $this->assertSame(array_intersect_key($firstDiagnostics, $diagnostics), $diagnostics, "build {$build}");
            $this->assertNotEmpty($diagnostics, "build {$build}");
        }

        // And the same as a fresh process staging the same site.
        $this->assertSame($this->staged($this->container()), $this->staged($container));
    }

    #[Test]
    public function a_later_build_sees_changed_templates_and_content()
    {
        $container = $this->container();
        $container[BuildRunner::class]->run();
        $before = $this->buildFolder();

        $layout = $this->site . '/resources/views/layouts/base.blade.php';
        $original = file_get_contents($layout);
        $this->rewrite($layout, str_replace('</body>', "<!-- changed layout -->\n</body>", $original), 10);

        $content = $this->site . '/pages/about/about.md';
        $originalContent = file_get_contents($content);
        $this->rewrite($content, $originalContent . "\n\nChanged paragraph.\n", 10);

        $container[BuildRunner::class]->run();
        $changed = $this->buildFolder();

        foreach (['index.html', 'about/index.html', 'blog/index.html', 'blog/page/2/index.html'] as $page) {
            $this->assertStringContainsString('<!-- changed layout -->', $changed[$page], $page);
        }
        $this->assertStringContainsString('<p>Changed paragraph.</p>', $changed['about/index.html']);

        // Put both back: the output is the first build's again.
        $this->rewrite($layout, $original, 20);
        $this->rewrite($content, $originalContent, 20);
        $container[BuildRunner::class]->run();

        $this->assertSame($before, $this->buildFolder());
    }

    #[Test]
    public function repeated_builds_do_not_grow_memory()
    {
        $container = $this->container();

        $container[BuildRunner::class]->run();
        $container[BuildRunner::class]->run();
        gc_collect_cycles();
        $settled = memory_get_usage();

        for ($build = 0; $build < 5; $build++) {
            $container[BuildRunner::class]->run();
        }
        gc_collect_cycles();

        $this->assertLessThan(256 * 1024, memory_get_usage() - $settled, 'Five more builds keep at most 256 KB');
    }

    #[Test]
    public function fifty_watch_builds_keep_memory_and_listeners_flat()
    {
        $container = $this->container();
        $output = new StreamOutput(fopen('/dev/null', 'w'));
        $container[Reporters::class]->attach($output, true);
        $loop = $container[WatchLoop::class];
        $notes = new BufferedOutput();
        $page = $this->site . '/pages/about/about.md';
        $original = file_get_contents($page);

        for ($build = 1; $build <= 50; $build++) {
            // Every build has something to write, and the reporters are attached
            // again as a driver restarting its stream would.
            $this->rewrite($page, $original . "\n\nBuild {$build}.\n", $build);
            $container[Reporters::class]->attach($output, true);
            $this->assertNull($loop->handle(['{"v":1,"type":"changed","paths":["pages/about/about.md"]}'], $notes));

            if ($build === 10) {
                gc_collect_cycles();
                $settled = memory_get_usage();
                $listeners = $container[ListenerProvider::class]->count();
            }
        }
        gc_collect_cycles();

        $this->assertSame('', $notes->fetch(), 'No build failed');
        $this->assertStringContainsString('Build 50.', file_get_contents($this->site . '/build/about/index.html'));
        $this->assertSame($listeners, $container[ListenerProvider::class]->count());
        $this->assertLessThan(256 * 1024, memory_get_usage() - $settled, 'Builds 11 to 50 keep at most 256 KB');
    }

    #[Test]
    public function a_template_saved_twice_in_one_second_is_picked_up_both_times()
    {
        $container = $this->container();
        $loop = $container[WatchLoop::class];
        $notes = new BufferedOutput();
        $layout = $this->site . '/resources/views/layouts/base.blade.php';
        $original = file_get_contents($layout);
        $second = time() + 30;
        $changed = ['{"v":1,"type":"changed","paths":["resources/views/layouts/base.blade.php"]}'];

        $loop->handle(['{"v":1,"type":"build"}'], $notes);

        // Pages and posts both render the layout, each with its own Blade: the
        // second compile leaves the compiled view one second past the template.
        foreach (['first', 'second', 'third'] as $save) {
            file_put_contents($layout, str_replace('</body>', "<!-- {$save} save -->\n</body>", $original));
            touch($layout, $second);
            $loop->handle($changed, $notes);

            foreach (['about/index.html', 'blog/index.html'] as $page) {
                $this->assertStringContainsString("<!-- {$save} save -->", $this->buildFolder()[$page], "{$save} save, {$page}");
            }
        }
        $this->assertSame('', $notes->fetch());
    }

    private function container(): Container
    {
        $container = (new ApplicationFactory(require(__DIR__ . '/../../src/dependencies.php')))->boot()->getContainer();
        $site = $this->site;
        $container['CWD'] = $container->factory(function () use ($site) {
            return $site;
        });

        return $container;
    }

    /**
     * @return array<string, string> Path in build/ => contents
     */
    private function buildFolder(): array
    {
        $files = [];
        $build = $this->site . '/build';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($build, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[substr($file->getPathname(), strlen($build) + 1)] = file_get_contents($file->getPathname());
        }

        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return array<string, int> Message and location => occurrences
     */
    private function counts(array $entries): array
    {
        $counts = [];

        foreach ($entries as $entry) {
            $counts[$entry['message'] . ' @ ' . $entry['location']] = $entry['count'];
        }

        return $counts;
    }

    private function staged(Container $container): array
    {
        return array_map(function ($file) {
            return $file instanceof SourceFile ? 'source:' . $file->path() : $file;
        }, $container[Builder::class]->stage()->files());
    }

    /**
     * Write $contents with an mtime $seconds ahead, as an editor saving later would.
     */
    private function rewrite(string $path, string $contents, int $seconds)
    {
        file_put_contents($path, $contents);
        touch($path, time() + $seconds);
    }

    private function copy(string $from, string $to)
    {
        mkdir($to, 0777, true);

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $target = $to . '/' . substr($item->getPathname(), strlen($from) + 1);

            if ($item->isDir()) {
                mkdir($target);
            } else {
                copy($item->getPathname(), $target);
                touch($target, $item->getMTime());
            }
        }
    }

    private function remove(string $path)
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($path);
    }
}
