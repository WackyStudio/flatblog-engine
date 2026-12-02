<?php
use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Templates\TemplateRenderer;
use PHPUnit\Framework\Attributes\Test;

class BuilderTest extends TestCase
{

    /**
     * @var Filesystem
     */
    private $fileSystem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fileSystem = $this->createVirtualFilesystemForPagesAndPosts();

        $this->app->getContainer()[Filesystem::class] = function() {
            return $this->fileSystem;
        };
        $this->app->getContainer()[TemplateRenderer::class] = function(){
            $path = __DIR__ . '/../helpers/views';
            $cache = __DIR__ . '/../temp';
            return new TemplateRenderer(new BladeInstance($path, $cache),  Mockery::mock(Config::class)->shouldReceive('all')->andReturn([])->getMock());
        };
    }

    private function builder()
    {
        return new Builder($this->app->getContainer()[BuildFileWriter::class], $this->app->getContainer());
    }

    #[Test]
    public function it_runs_through_all_builders_and_builds_site()
    {
        $this->builder()->build();

        $this->assertTrue($this->fileSystem->has('build'));
        $this->assertTrue($this->fileSystem->has('build/index.html'));
        $this->assertTrue($this->fileSystem->has('build/about/index.html'));
        $this->assertTrue($this->fileSystem->has('build/parent/child/index.html'));
        $this->assertTrue($this->fileSystem->has('build/parent/child/second-child/index.html'));
        $this->assertTrue($this->fileSystem->has('build/blog/index.html'));
        $this->assertTrue($this->fileSystem->has('build/blog/categories/index.html'));
        $this->assertTrue($this->fileSystem->has('build/blog/frontend/index.html'));
        $this->assertTrue($this->fileSystem->has('build/blog/backend/index.html'));
        $this->assertTrue($this->fileSystem->has('build/blog/frontend/sass-tricks-you-should-know/index.html'));
        $this->assertTrue($this->fileSystem->has('build/blog/backend/do-you-really-need-a-backend-for-that/index.html'));
        $this->assertTrue($this->fileSystem->has('build/images/someimage.jpg'));
        $this->assertTrue($this->fileSystem->has('build/images/second-child-image.bmp'));
        $this->assertTrue($this->fileSystem->has('build/images/childImage.gif'));
        $this->assertTrue($this->fileSystem->has('build/images/parentImage.png'));
        $this->assertTrue($this->fileSystem->has('build/images/aboutImage.jpg'));
        $this->assertTrue($this->fileSystem->has('build/sitemap.txt'));
        $this->assertTrue($this->fileSystem->has(BuildFileWriter::MANIFEST));
    }

    #[Test]
    public function stage_builds_everything_in_memory_and_writes_nothing()
    {
        $output = $this->builder()->stage();

        $this->assertTrue($output->has('index.html'));
        $this->assertTrue($output->has('blog/frontend/sass-tricks-you-should-know/index.html'));
        $this->assertTrue($output->has('images/someimage.jpg'));
        $this->assertTrue($output->has('sitemap.txt'));
        $this->assertFalse($this->fileSystem->has('build'));
        $this->assertFalse($this->fileSystem->has(BuildFileWriter::MANIFEST));
    }

    #[Test]
    public function a_first_build_without_a_manifest_deletes_nothing()
    {
        $this->fileSystem->write('build/testClearing.txt', 'some content');
        $this->fileSystem->write('build/stale/index.html', 'left by an old build');
        $this->fileSystem->write('build/css/style.css', 'css');
        $this->fileSystem->write('build/js/app.js', 'js');

        $this->builder()->build();

        $this->assertTrue($this->fileSystem->has('build/testClearing.txt'));
        $this->assertTrue($this->fileSystem->has('build/stale/index.html'));
        $this->assertTrue($this->fileSystem->has('build/css/style.css'));
        $this->assertTrue($this->fileSystem->has('build/js/app.js'));
        $this->assertTrue($this->fileSystem->has('build/about/index.html'));
    }

    #[Test]
    public function clean_deletes_leftovers_by_the_old_extension_rule_once()
    {
        $this->fileSystem->write('build/testClearing.txt', 'some content');
        $this->fileSystem->write('build/stale/index.html', 'left by an old build');
        $this->fileSystem->write('build/css/style.css', 'css');
        $this->fileSystem->write('build/js/app.js', 'js');
        $this->fileSystem->write('build/fonts/a.woff2', 'font');

        $this->builder()->build(true);

        $this->assertFalse($this->fileSystem->has('build/testClearing.txt'));
        $this->assertFalse($this->fileSystem->has('build/stale/index.html'));
        $this->assertFalse($this->fileSystem->directoryExists('build/stale'));
        $this->assertTrue($this->fileSystem->has('build/css/style.css'));
        $this->assertTrue($this->fileSystem->has('build/js/app.js'));
        $this->assertTrue($this->fileSystem->has('build/fonts/a.woff2'));
        $this->assertTrue($this->fileSystem->has('build/about/index.html'));
    }

}
