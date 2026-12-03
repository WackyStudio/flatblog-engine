<?php

use PHPUnit\Framework\Attributes\Test;

/**
 * Runs the real `flatblog watch --stdio` on a copy of the fixture site, feeds it
 * messages on stdin and reads its events from stdout, as the Vite plugin will.
 */
class WatchProcessTest extends PHPUnit\Framework\TestCase
{
    const TIMEOUT = 20.0;

    private $site;
    private $process;
    private $pipes = [];
    private $buffer = '';

    protected function setUp(): void
    {
        $this->site = sys_get_temp_dir() . '/flatblog-watch-' . bin2hex(random_bytes(4));
        $this->copy(realpath(__DIR__ . '/../fixtures/site'), $this->site);
        mkdir($this->site . '/temp');
        $this->site = realpath($this->site);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->process)) {
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($this->process);
            proc_close($this->process);
        }
        exec('rm -rf ' . escapeshellarg($this->site));
    }

    private function start(array $command = ['watch', '--stdio'])
    {
        $this->process = proc_open(
            array_merge([PHP_BINARY, '-d', 'date.timezone=UTC', '-d', 'display_errors=1', realpath(__DIR__ . '/../../flatblog')], $command),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $this->pipes,
            $this->site
        );
        stream_set_blocking($this->pipes[1], false);
        stream_set_blocking($this->pipes[2], false);
    }

    private function send(string ...$messages)
    {
        // One write: the engine reads them as one batch.
        fwrite($this->pipes[0], implode('', array_map(function ($message) {
            return $message . "\n";
        }, $messages)));
        fflush($this->pipes[0]);
    }

    /**
     * Read events until one named in $until arrives (included), or fail after TIMEOUT.
     *
     * @return array[]
     */
    private function events(array $until = ['BuildFinished', 'BuildFailed']): array
    {
        $events = [];
        $deadline = microtime(true) + self::TIMEOUT;

        while (true) {
            while (($end = strpos($this->buffer, "\n")) !== false) {
                $line = substr($this->buffer, 0, $end);
                $this->buffer = substr($this->buffer, $end + 1);
                $event = json_decode($line, true);
                $this->assertIsArray($event, "stdout line is not JSON: {$line}");
                $this->assertSame(1, $event['v']);
                $events[] = $event;

                if (in_array($event['event'], $until, true)) {
                    return $events;
                }
            }

            $left = $deadline - microtime(true);
            if ($left <= 0) {
                $this->fail('Timed out; stderr: ' . stream_get_contents($this->pipes[2]) . ' events: ' . json_encode($events));
            }

            $read = [$this->pipes[1]];
            $write = $except = null;
            if (stream_select($read, $write, $except, 0, (int) min($left * 1e6, 200000)) > 0) {
                $chunk = fread($this->pipes[1], 65536);
                if ($chunk === '' && feof($this->pipes[1])) {
                    $this->fail('stdout closed; stderr: ' . stream_get_contents($this->pipes[2]) . ' events: ' . json_encode($events));
                }
                $this->buffer .= $chunk;
            }
        }
    }

    /**
     * @var array[] Events printed after the last events() call, see exitCode().
     */
    private $rest = [];

    /**
     * Wait for the process to end and return its exit code. With $nothingMore, assert it
     * printed nothing after the last event read; otherwise keep those in $rest.
     */
    private function exitCode(bool $nothingMore = true): int
    {
        $deadline = microtime(true) + self::TIMEOUT;
        while (($status = proc_get_status($this->process))['running']) {
            $this->assertLessThan($deadline, microtime(true), 'The process did not exit');
            $this->buffer .= stream_get_contents($this->pipes[1]);
            usleep(10000);
        }
        $rest = $this->buffer . stream_get_contents($this->pipes[1]);
        $this->buffer = '';

        if ($nothingMore) {
            $this->assertSame('', $rest, 'Nothing after the last event');
        }

        $this->rest = array_map(function ($line) {
            return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }, array_filter(explode("\n", $rest)));

        return $status['exitcode'];
    }

    private function names(array $events): array
    {
        return array_column($events, 'event');
    }

    private function paths(array $events, string $name): array
    {
        $paths = array_column(array_filter($events, function ($event) use ($name) {
            return $event['event'] === $name;
        }), 'path');
        sort($paths, SORT_STRING);

        return $paths;
    }

    /**
     * Write $contents with a later mtime, as an editor saving later would.
     */
    private function rewrite(string $path, string $contents, int $seconds)
    {
        file_put_contents($this->site . '/' . $path, $contents);
        touch($this->site . '/' . $path, time() + $seconds);
    }

    #[Test]
    public function it_builds_on_request_and_writes_only_what_changed()
    {
        $this->start();
        $this->assertSame(['Ready'], $this->names($this->events(['Ready'])));

        // First build: everything is new.
        $this->send('{"v":1,"type":"build"}');
        $events = $this->events();
        $this->assertSame('BuildStarted', $events[0]['event']);
        $this->assertSame('BuildFinished', end($events)['event']);
        $this->assertSame(end($events)['files'], end($events)['written']);

        // Nothing changed: nothing written.
        $this->send('{"v":1,"type":"build"}');
        $this->assertSame([], $this->paths($this->events(), 'FileWritten'));

        // A post body: only that post's page.
        $post = 'posts/News/second-update/content.md';
        $this->rewrite($post, file_get_contents($this->site . '/' . $post) . "\n\nA new paragraph.\n", 10);
        $this->send('{"v":1,"type":"changed","paths":["' . $post . '"]}');
        $events = $this->events();
        $this->assertSame(['blog/news/second-update/index.html'], $this->paths($events, 'FileWritten'));
        $this->assertStringContainsString('A new paragraph.', file_get_contents($this->site . '/build/blog/news/second-update/index.html'));

        // An image replaced, given as an absolute path: only that image.
        $image = 'posts/News/second-update/images/update.gif';
        $this->rewrite($image, file_get_contents($this->site . '/' . $image) . 'x', 10);
        $this->send('{"v":1,"type":"changed","paths":["' . $this->site . '/' . $image . '"]}');
        $this->assertSame(['images/update.gif'], $this->paths($this->events(), 'FileWritten'));

        // A broken template fails the build; the process keeps running.
        $layout = 'resources/views/layouts/base.blade.php';
        $original = file_get_contents($this->site . '/' . $layout);
        $this->rewrite($layout, "@include('does-not-exist')\n" . $original, 20);
        $this->send('{"v":1,"type":"changed","paths":["' . $layout . '"]}');
        $events = $this->events();
        $this->assertSame('BuildFailed', end($events)['event']);
        $this->assertSame([], $this->paths($events, 'FileWritten'));

        // Fixed less than a second later in a different way: picked up.
        $this->rewrite($layout, str_replace('</body>', "<!-- fixed -->\n</body>", $original), 20);
        $this->send('{"v":1,"type":"changed","paths":["' . $layout . '"]}');
        $events = $this->events();
        $this->assertSame('BuildFinished', end($events)['event']);
        $this->assertContains('index.html', $this->paths($events, 'FileWritten'));
        $this->assertStringContainsString('<!-- fixed -->', file_get_contents($this->site . '/build/index.html'));

        // Several batches in one write: one build.
        $this->rewrite($post, file_get_contents($this->site . '/' . $post) . "\nMore.\n", 30);
        $this->send(
            '{"v":1,"type":"changed","paths":["' . $post . '"]}',
            '{"v":1,"type":"changed","paths":["' . $image . '"]}',
            '{"v":1,"type":"build"}'
        );
        $this->assertSame(1, count(array_keys($this->names($this->events()), 'BuildStarted')));

        // Batches sent while a build runs: at most one follow-up build.
        $this->rewrite($post, file_get_contents($this->site . '/' . $post) . "\nEven more.\n", 40);
        $this->send('{"v":1,"type":"changed","paths":["' . $post . '"]}');
        usleep(5000);
        $this->send('{"v":1,"type":"changed","paths":["' . $image . '"]}');
        $this->send('{"v":1,"type":"changed","paths":["' . $layout . '"]}');
        $this->send('{"v":1,"type":"build"}', '{"v":1,"type":"shutdown_soon_unknown"}');
        $events = $this->events();
        // Everything that arrived during that build gets one follow-up build at most.
        $this->send('{"v":1,"type":"shutdown"}');
        $this->assertSame(0, $this->exitCode(false));
        $events = array_merge($events, $this->rest);
        $this->assertContains(count(array_keys($this->names($events), 'BuildStarted')), [1, 2]);
        $this->assertSame(count(array_keys($this->names($events), 'BuildStarted')), count(array_keys($this->names($events), 'BuildFinished')));
        $this->assertStringContainsString('ignored a message of unknown type', stream_get_contents($this->pipes[2]));

        // The watched build/ is exactly what a fresh build of the same site makes.
        $watched = $this->hashes($this->site . '/build');
        // build/ as in the fixture (it holds files the engine does not own), no manifest.
        exec('rm -rf ' . escapeshellarg($this->site . '/build') . ' ' . escapeshellarg($this->site . '/temp/build-manifest.json'));
        $this->copy(realpath(__DIR__ . '/../fixtures/site/build'), $this->site . '/build');
        $this->start(['build']);
        $this->assertSame(0, $this->exitCode2());
        $this->assertSame($this->hashes($this->site . '/build'), $watched);
    }

    #[Test]
    public function an_edited_image_is_the_only_one_processed_and_written_again()
    {
        if (!extension_loaded('gd') && !extension_loaded('imagick')) {
            $this->markTestSkipped('needs ext-gd or ext-imagick');
        }

        file_put_contents($this->site . '/config.yml', "\nimages:\n  widths: [1]\n  formats: [webp]\n", FILE_APPEND);
        $variants = function (array $events, bool $cached) {
            $sources = [];
            foreach ($events as $event) {
                if ($event['event'] === 'ImageProcessed' && isset($event['variant']) && $event['variant']['cached'] === $cached) {
                    $sources[$event['source']] = true;
                }
            }
            ksort($sources, SORT_STRING);

            return array_keys($sources);
        };

        $this->start();
        $this->events(['Ready']);
        $this->send('{"v":1,"type":"build"}');
        $first = $this->events();
        $this->assertSame('BuildFinished', end($first)['event']);
        $this->assertContains('posts/News/launch-day/images/launch.png', $variants($first, false));
        $this->assertFileExists($this->site . '/build/images/launch-1w.png');
        $this->assertFileExists($this->site . '/build/images/launch.png.webp');

        // Nothing changed: every variant from the cache, nothing written.
        $this->send('{"v":1,"type":"build"}');
        $events = $this->events();
        $this->assertSame([], $variants($events, false));
        $this->assertSame($variants($first, false), $variants($events, true));
        $this->assertSame([], $this->paths($events, 'FileWritten'));

        // One image replaced by another picture.
        $image = 'posts/News/launch-day/images/launch.png';
        $this->rewrite($image, $this->bluePng(), 10);
        $this->send('{"v":1,"type":"changed","paths":["' . $image . '"]}');
        $events = $this->events();
        $this->assertSame([$image], $variants($events, false), 'Only the edited image is processed');
        $this->assertSame(['images/launch-1w.png', 'images/launch-1w.png.webp', 'images/launch.png', 'images/launch.png.webp'], $this->paths($events, 'FileWritten'));

        $this->send('{"v":1,"type":"shutdown"}');
        $this->assertSame(0, $this->exitCode());
    }

    /**
     * A 2 x 2 blue PNG, unlike every image in the fixture.
     */
    private function bluePng(): string
    {
        if (extension_loaded('gd')) {
            $image = imagecreatetruecolor(2, 2);
            imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
            ob_start();
            imagepng($image);

            return ob_get_clean();
        }

        $image = new Imagick();
        $image->newImage(2, 2, new ImagickPixel('blue'), 'png');

        return $image->getImageBlob();
    }

    #[Test]
    public function a_change_that_needs_a_new_process_ends_it_with_restart_required()
    {
        $this->start();
        $this->events(['Ready']);

        $this->send('{"v":1,"type":"changed","paths":["posts/News/second-update/content.md","' . $this->site . '/config.yml"]}');

        $events = $this->events(['RestartRequired']);
        $this->assertSame(['RestartRequired'], $this->names($events), 'No build');
        $this->assertSame([$this->site . '/config.yml'], $events[0]['paths']);
        $this->assertSame(0, $this->exitCode());
    }

    #[Test]
    public function the_end_of_input_ends_the_process()
    {
        $this->start();
        $this->events(['Ready']);
        fclose($this->pipes[0]);

        $this->assertSame(0, $this->exitCode());
    }

    #[Test]
    public function build_accepts_changed_paths_for_external_watchers()
    {
        $this->start(['build', '--changed', 'posts/News/second-update/content.md', 'resources/views/page.blade.php', '--json']);
        $events = $this->events();
        $this->assertSame('BuildFinished', end($events)['event']);
        $this->assertSame(0, $this->exitCode());

        $this->start(['build', '--changed', 'posts/News/second-update/content.md']);
        $this->assertSame(0, $this->exitCode2());

        $this->start(['build', 'posts/News/second-update/content.md']);
        $this->assertNotSame(0, $this->exitCode2());
        $this->assertStringContainsString('Paths are only accepted after --changed', stream_get_contents($this->pipes[2]));
    }

    /**
     * Exit code of a process whose stdout is human output (not checked).
     */
    private function exitCode2(): int
    {
        $deadline = microtime(true) + self::TIMEOUT;
        while (($status = proc_get_status($this->process))['running']) {
            $this->assertLessThan($deadline, microtime(true), 'The process did not exit');
            stream_get_contents($this->pipes[1]);
            usleep(10000);
        }
        $this->buffer = '';

        return $status['exitcode'];
    }

    private function hashes(string $directory): array
    {
        $hashes = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $item) {
            $hashes[substr($item->getPathname(), strlen($directory) + 1)] = hash_file('sha256', $item->getPathname());
        }
        ksort($hashes, SORT_STRING);

        return $hashes;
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
}
