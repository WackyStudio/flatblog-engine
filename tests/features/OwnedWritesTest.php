<?php
use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Templates\TemplateRenderer;

/**
 * Two builds in a row against the same site: the second build owns only what
 * the first one wrote.
 */
class OwnedWritesTest extends TestCase
{
    const OLD = 1000000000;

    /**
     * @var Filesystem
     */
    private $fileSystem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fileSystem = $this->createVirtualFilesystemForPagesAndPosts();

        $this->app->getContainer()[Filesystem::class] = function () {
            return $this->fileSystem;
        };
        $this->app->getContainer()[TemplateRenderer::class] = function () {
            return new TemplateRenderer(
                new BladeInstance(__DIR__ . '/../helpers/views', __DIR__ . '/../temp'),
                Mockery::mock(Config::class)->shouldReceive('all')->andReturn([])->getMock()
            );
        };
    }

    private function build()
    {
        return (new Builder($this->app->getContainer()[BuildFileWriter::class], $this->app->getContainer()))->build();
    }

    /**
     * Give every file under build/ an old mtime, so a rewrite is visible.
     */
    private function backdateBuild()
    {
        foreach ($this->fileSystem->listContents('build', true) as $item) {
            if ($item->isFile()) {
                $this->fileSystem->write($item->path(), $this->fileSystem->read($item->path()), ['timestamp' => self::OLD]);
            }
        }
    }

    /**
     * @return array<string, array{string, int}> path => [contents, mtime] for build/ and the manifest
     */
    private function snapshot()
    {
        $files = [];

        foreach ($this->fileSystem->listContents('build', true) as $item) {
            if ($item->isFile()) {
                $files[$item->path()] = [$this->fileSystem->read($item->path()), $item->lastModified()];
            }
        }

        ksort($files);
        $files[BuildFileWriter::MANIFEST] = $this->fileSystem->read(BuildFileWriter::MANIFEST);

        return $files;
    }

    private function foreignFiles()
    {
        return [
            'build/.vite/manifest.json' => '{"app.js":{"file":"assets/app-abc123.js"}}',
            'build/robots.txt' => "User-agent: *\n",
            'build/assets/x-abc123.png' => 'hashed image from vite',
            'build/assets/app-abc123.js' => 'js',
            'build/_redirects' => '/old /new',
        ];
    }

    #[Test]
    public function the_second_build_keeps_foreign_files_removes_stale_owned_files_and_rewrites_nothing_unchanged()
    {
        $this->fileSystem->write('posts/Frontend/sass-tricks-you-should-know/images/extra.png', 'png');
        $this->build();
        $this->assertTrue($this->fileSystem->has('build/images/extra.png'));

        foreach ($this->foreignFiles() as $path => $contents) {
            $this->fileSystem->write($path, $contents);
        }

        // Between the builds: one page and one post image disappear, one page changes.
        $this->fileSystem->deleteDirectory('pages/parent/child/second-child');
        $this->fileSystem->delete('posts/Frontend/sass-tricks-you-should-know/images/extra.png');
        $this->fileSystem->write('pages/about/settings.yml', implode(PHP_EOL, [
            'template: test-page',
            'header: Changed header',
            'sections: dir:sections',
            'content: file:content.md',
        ]));

        $this->assertTrue($this->fileSystem->has('build/parent/child/second-child/index.html'));
        $this->assertTrue($this->fileSystem->has('build/images/second-child-image.bmp'));
        $this->backdateBuild();

        $plan = $this->build();

        foreach ($this->foreignFiles() as $path => $contents) {
            $this->assertSame($contents, $this->fileSystem->read($path), "{$path} is not the engine's and must survive");
        }

        // Stale engine-owned files are removed, with the folders they leave empty.
        $this->assertFalse($this->fileSystem->has('build/parent/child/second-child/index.html'));
        $this->assertFalse($this->fileSystem->directoryExists('build/parent/child/second-child'));
        $this->assertFalse($this->fileSystem->has('build/images/second-child-image.bmp'));
        $this->assertFalse($this->fileSystem->has('build/images/extra.png'));
        $this->assertTrue($this->fileSystem->has('build/parent/child/index.html'));

        // Only the changed page and the sitemap (one page fewer) were rewritten; everything else kept its mtime.
        $this->assertSame(['about/index.html', 'sitemap.txt'], $plan['write']);
        $this->assertSame('<h1>Changed header</h1>', $this->fileSystem->read('build/about/index.html'));
        $this->assertNotSame(self::OLD, $this->fileSystem->lastModified('build/about/index.html'));
        foreach (['build/index.html', 'build/blog/index.html', 'build/images/someimage.jpg', 'build/parent/child/index.html'] as $path) {
            $this->assertSame(self::OLD, $this->fileSystem->lastModified($path), "{$path} is unchanged and must not be rewritten");
        }

        $manifest = json_decode($this->fileSystem->read(BuildFileWriter::MANIFEST), true);
        $this->assertArrayNotHasKey('parent/child/second-child/index.html', $manifest['files']);
        $this->assertArrayNotHasKey('robots.txt', $manifest['files']);
        $this->assertSame(hash('xxh128', '<h1>Changed header</h1>'), $manifest['files']['about/index.html']);
    }

    #[Test]
    public function a_stale_file_someone_else_has_overwritten_is_kept()
    {
        $this->build();
        $this->fileSystem->write('build/images/second-child-image.bmp', 'replaced by another tool');
        $this->fileSystem->deleteDirectory('pages/parent/child/second-child');

        $this->build();

        $this->assertSame('replaced by another tool', $this->fileSystem->read('build/images/second-child-image.bmp'));
        $manifest = json_decode($this->fileSystem->read(BuildFileWriter::MANIFEST), true);
        $this->assertArrayNotHasKey('images/second-child-image.bmp', $manifest['files']);
    }

    #[Test]
    public function a_missing_or_broken_manifest_deletes_nothing()
    {
        $this->build();
        $this->fileSystem->write(BuildFileWriter::MANIFEST, 'not json');
        $this->fileSystem->deleteDirectory('pages/parent/child/second-child');

        $this->build();

        $this->assertTrue($this->fileSystem->has('build/parent/child/second-child/index.html'));

        $this->fileSystem->delete(BuildFileWriter::MANIFEST);
        $this->fileSystem->deleteDirectory('pages/about');

        $this->build();

        $this->assertTrue($this->fileSystem->has('build/about/index.html'));
    }

    #[Test]
    public function a_failure_mid_build_leaves_build_byte_identical()
    {
        $this->build();
        $this->fileSystem->write('build/robots.txt', "User-agent: *\n");
        $before = $this->snapshot();

        // Pages render fine with the new header; the posts builder then fails on a bad date.
        $this->fileSystem->write('pages/about/settings.yml', "template: test-page\nheader: Should never be published");
        $this->fileSystem->deleteDirectory('pages/parent/child');
        $this->fileSystem->write('posts/Backend/broken/settings.yml', implode(PHP_EOL, [
            'title: Broken', 'summary: s', 'image: i', 'thumbnail: t', 'content: c', 'alt: a', 'featured_post: false',
            'seo_title: s', 'seo_description: s', 'seo_keywords: s', 'fb_url: f', 'header_image: h',
            'date: "not a date"',
        ]));

        try {
            $this->build();
            $this->fail('The build should have failed');
        } catch (\WackyStudio\Flatblog\Exceptions\InvalidDateGivenInSettingsFileException $e) {
            // expected
        }

        $this->assertSame($before, $this->snapshot());
    }
}
