<?php
use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Output\BuildOutput;

/**
 * The writer skips reading a build/ file whose size and mtime are what the
 * manifest recorded, and still notices every change another tool makes.
 * On the local disk, because mtimes are what this is about.
 */
class BuildFileWriterStatTest extends PHPUnit\Framework\TestCase
{
    /**
     * @var string
     */
    private $root;
    /**
     * @var ReadCountingAdapter
     */
    private $adapter;
    /**
     * @var Filesystem
     */
    private $filesystem;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flatblog-stat-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/temp', 0777, true);
        $this->adapter = new ReadCountingAdapter(new LocalFilesystemAdapter($this->root));
        $this->filesystem = new Filesystem($this->adapter);
    }

    protected function tearDown(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    private function publish(array $pages): array
    {
        $output = new BuildOutput();
        $output->putPages($pages);
        $this->adapter->reads = [];

        return (new BuildFileWriter($this->filesystem))->publish($output);
    }

    private function age(string $path, int $seconds)
    {
        touch($this->root . '/build/' . $path, time() - $seconds);
        clearstatcache();
    }

    private function manifest(): array
    {
        return json_decode(file_get_contents($this->root . '/' . BuildFileWriter::MANIFEST), true);
    }

    /**
     * Publish so that the manifest holds a stat for every page: written long ago.
     */
    private function settle(array $pages)
    {
        $this->publish($pages);
        foreach (array_keys($pages) as $url) {
            $this->age($url . '/index.html', 100);
        }
        $this->publish($pages);
        $this->assertSame(array_map(function ($url) {
            return $url . '/index.html';
        }, array_keys($pages)), array_keys($this->manifest()['stat']));
    }

    #[Test]
    public function a_file_written_this_second_gets_no_stat_and_is_read_next_time()
    {
        $this->publish(['a' => 'one']);
        $this->assertSame([], $this->manifest()['stat']);

        $plan = $this->publish(['a' => 'one']);

        $this->assertSame(['a/index.html'], $plan['unchanged']);
        $this->assertSame(['build/a/index.html'], $this->adapter->reads);
    }

    #[Test]
    public function an_unchanged_file_with_the_recorded_size_and_mtime_is_not_read()
    {
        $this->settle(['a' => 'one', 'b' => 'two']);

        $plan = $this->publish(['a' => 'one', 'b' => 'two']);

        $this->assertSame(['a/index.html', 'b/index.html'], $plan['unchanged']);
        $this->assertSame([], $plan['write']);
        $this->assertSame([], $this->adapter->reads);
        $this->assertSame(['a/index.html', 'b/index.html'], array_keys($this->manifest()['stat']), 'Stats carry over');
    }

    #[Test]
    public function new_content_is_written_without_reading_the_old_file()
    {
        $this->settle(['a' => 'one']);

        $plan = $this->publish(['a' => 'ONE!']);

        $this->assertSame(['a/index.html'], $plan['write']);
        $this->assertSame('ONE!', file_get_contents($this->root . '/build/a/index.html'));
    }

    #[Test]
    public function a_file_changed_by_another_tool_to_the_same_size_is_noticed_by_its_mtime()
    {
        $this->settle(['a' => 'one']);
        file_put_contents($this->root . '/build/a/index.html', 'six');
        $this->age('a/index.html', 50);

        $plan = $this->publish(['a' => 'one']);

        $this->assertSame(['a/index.html'], $plan['write']);
        $this->assertSame(['build/a/index.html'], $this->adapter->reads);
        $this->assertSame('one', file_get_contents($this->root . '/build/a/index.html'));
    }

    #[Test]
    public function a_file_changed_by_another_tool_with_the_same_mtime_is_noticed_by_its_size()
    {
        $this->settle(['a' => 'one']);
        $mtime = filemtime($this->root . '/build/a/index.html');
        file_put_contents($this->root . '/build/a/index.html', 'other');
        touch($this->root . '/build/a/index.html', $mtime);
        clearstatcache();

        $plan = $this->publish(['a' => 'one']);

        $this->assertSame(['a/index.html'], $plan['write']);
        $this->assertSame('one', file_get_contents($this->root . '/build/a/index.html'));
    }

    #[Test]
    public function a_deleted_file_is_written_again()
    {
        $this->settle(['a' => 'one']);
        unlink($this->root . '/build/a/index.html');

        $plan = $this->publish(['a' => 'one']);

        $this->assertSame(['a/index.html'], $plan['write']);
        $this->assertSame('one', file_get_contents($this->root . '/build/a/index.html'));
    }

    #[Test]
    public function a_version_1_manifest_stat_is_not_trusted()
    {
        $this->settle(['a' => 'one']);
        $manifest = $this->manifest();
        $manifest['hash'] = 'sha256';
        $manifest['files']['a/index.html'] = hash('sha256', 'one');
        file_put_contents($this->root . '/' . BuildFileWriter::MANIFEST, json_encode($manifest));

        $plan = $this->publish(['a' => 'one']);

        $this->assertSame(['a/index.html'], $plan['unchanged']);
        $this->assertSame(['build/a/index.html'], $this->adapter->reads);
    }
}

/**
 * Passes everything through and remembers which paths were read.
 */
class ReadCountingAdapter implements FilesystemAdapter
{
    public $reads = [];
    private $inner;

    public function __construct(FilesystemAdapter $inner)
    {
        $this->inner = $inner;
    }

    public function fileExists(string $path): bool { return $this->inner->fileExists($path); }
    public function directoryExists(string $path): bool { return $this->inner->directoryExists($path); }
    public function write(string $path, string $contents, Config $config): void { $this->inner->write($path, $contents, $config); }
    public function writeStream(string $path, $contents, Config $config): void { $this->inner->writeStream($path, $contents, $config); }
    public function read(string $path): string { if (strpos($path, 'build/') === 0) { $this->reads[] = $path; } return $this->inner->read($path); }
    public function readStream(string $path) { if (strpos($path, 'build/') === 0) { $this->reads[] = $path; } return $this->inner->readStream($path); }
    public function delete(string $path): void { $this->inner->delete($path); }
    public function deleteDirectory(string $path): void { $this->inner->deleteDirectory($path); }
    public function createDirectory(string $path, Config $config): void { $this->inner->createDirectory($path, $config); }
    public function setVisibility(string $path, string $visibility): void { $this->inner->setVisibility($path, $visibility); }
    public function visibility(string $path): FileAttributes { return $this->inner->visibility($path); }
    public function mimeType(string $path): FileAttributes { return $this->inner->mimeType($path); }
    public function lastModified(string $path): FileAttributes { return $this->inner->lastModified($path); }
    public function fileSize(string $path): FileAttributes { return $this->inner->fileSize($path); }
    public function listContents(string $path, bool $deep): iterable { return $this->inner->listContents($path, $deep); }
    public function move(string $source, string $destination, Config $config): void { $this->inner->move($source, $destination, $config); }
    public function copy(string $source, string $destination, Config $config): void { $this->inner->copy($source, $destination, $config); }
}
