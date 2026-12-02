<?php

use PHPUnit\Framework\Attributes\Test;

/**
 * Runs the real `flatblog build --json` on a copy of the fixture site, in its own
 * process, so anything PHP or a template prints to stdout would show up.
 */
class JsonStreamProcessTest extends PHPUnit\Framework\TestCase
{
    private function copyFixture(string $name): string
    {
        $target = __DIR__ . '/../temp/process/' . $name;
        $this->remove($target);
        mkdir($target . '/temp', 0777, true);

        $source = realpath(__DIR__ . '/../fixtures/site');
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($items as $item) {
            $path = $target . substr($item->getPathname(), strlen($source));
            if ($item->isDir()) {
                if (!is_dir($path)) {
                    mkdir($path);
                }
            } else {
                copy($item->getPathname(), $path);
            }
        }

        return realpath($target);
    }

    private function remove(string $path)
    {
        if (!file_exists($path)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }

    /**
     * @return array [exit code, stdout, stderr]
     */
    private function flatblog(string $site, array $arguments)
    {
        $command = array_merge(
            [PHP_BINARY, '-d', 'date.timezone=UTC', '-d', 'display_errors=1', realpath(__DIR__ . '/../../flatblog'), 'build'],
            $arguments
        );
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $site);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    /**
     * @return array<string, string> path => sha256
     */
    private function hashes(string $directory)
    {
        $hashes = [];
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            $hashes[substr($item->getPathname(), strlen($directory) + 1)] = hash_file('sha256', $item->getPathname());
        }
        ksort($hashes, SORT_STRING);

        return $hashes;
    }

    #[Test]
    public function every_stdout_line_is_a_versioned_json_event_and_build_output_matches_a_human_build()
    {
        $jsonSite = $this->copyFixture('json');
        $humanSite = $this->copyFixture('human');

        [$exitCode, $stdout] = $this->flatblog($jsonSite, ['--json']);
        $this->assertSame(0, $exitCode);

        $names = [];
        foreach (explode("\n", rtrim($stdout, "\n")) as $number => $line) {
            $event = json_decode($line, true);
            $this->assertIsArray($event, "stdout line {$number} is not JSON: {$line}");
            $this->assertSame(1, $event['v'] ?? null, "stdout line {$number} has no v:1");
            $this->assertArrayHasKey('event', $event);
            $names[] = $event['event'];
        }

        $this->assertSame('BuildStarted', $names[0]);
        $this->assertSame('BuildFinished', end($names));
        $this->assertContains('FileWritten', $names);
        $this->assertContains('PageRendered', $names);

        [$exitCode, $display, $stderr] = $this->flatblog($humanSite, []);
        $this->assertSame(0, $exitCode);
        // Not a terminal: no progress counter on stderr.
        $this->assertSame('', $stderr);
        $this->assertStringStartsWith("Building...\nBuild finished · ", $display);

        $this->assertSame($this->hashes($humanSite . '/build'), $this->hashes($jsonSite . '/build'));
    }
}
