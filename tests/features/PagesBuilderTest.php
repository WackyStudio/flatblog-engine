<?php
use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Builders\PagesBuilder;
use WackyStudio\Flatblog\Factories\PageEntityFactory;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use WackyStudio\Flatblog\Templates\TemplateRenderer;
use PHPUnit\Framework\Attributes\Test;

class PagesBuilderTest extends TestCase
{

    protected function setUp(): void
    {
        parent::setUp();
    }
    
    protected function tearDown(): void
    {
        parent::tearDown();
    }
    
    #[Test]
    public function it_builds_pages()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $this->app->getContainer()[Filesystem::class] = function() use($fileSystem){
            return $fileSystem;
        };
        $rawEntities = ($this->app->getContainer()[RawEntityFactory::class])->getEntitiesForDirectory('pages');

        $this->app->getContainer()[TemplateRenderer::class] = function(){
            $path = __DIR__ . '/../helpers/views';
            $cache = __DIR__ . '/../temp';
            return new TemplateRenderer(new BladeInstance($path, $cache), $this->app->getContainer()['config']);
        };

        $pagesBuilder = new PagesBuilder($rawEntities, $this->app->getContainer()[PageEntityFactory::class], $this->app->getContainer()[TemplateRenderer::class], $this->app->getContainer()['config']);

        $pages = $pagesBuilder->build();

        $expectedContent = implode(PHP_EOL, [
           '<h1>Test header</h1>'
        ]);

        $this->assertEquals($expectedContent, $pages['about']);
    }

    #[Test]
    public function it_builds_subpages()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $this->app->getContainer()[Filesystem::class] = function() use($fileSystem){
            return $fileSystem;
        };
        $rawEntities = ($this->app->getContainer()[RawEntityFactory::class])->getEntitiesForDirectory('pages');

        $this->app->getContainer()[TemplateRenderer::class] = function(){
            $path = __DIR__ . '/../helpers/views';
            $cache = __DIR__ . '/../temp';
            return new TemplateRenderer(new BladeInstance($path, $cache), $this->app->getContainer()['config']);
        };

        $pagesBuilder = new PagesBuilder($rawEntities, $this->app->getContainer()[PageEntityFactory::class], $this->app->getContainer()[TemplateRenderer::class], $this->app->getContainer()['config']);

        $pages = $pagesBuilder->build();

        $expectedContent = implode(PHP_EOL, [
            '<h1>Test header</h1>'
        ]);

        $this->assertEquals($expectedContent, $pages['parent/child']);
        $this->assertEquals($expectedContent, $pages['parent/child/second-child']);
    }

    #[Test]
    public function it_builds_a_frontpage()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $this->app->getContainer()[Filesystem::class] = function() use($fileSystem){
            return $fileSystem;
        };
        $rawEntities = ($this->app->getContainer()[RawEntityFactory::class])->getEntitiesForDirectory('pages');

        $this->app->getContainer()[TemplateRenderer::class] = function(){
            $path = __DIR__ . '/../helpers/views';
            $cache = __DIR__ . '/../temp';
            return new TemplateRenderer(new BladeInstance($path, $cache), $this->app->getContainer()['config']);
        };

        $pagesBuilder = new PagesBuilder($rawEntities, $this->app->getContainer()[PageEntityFactory::class], $this->app->getContainer()[TemplateRenderer::class], $this->app->getContainer()['config']);

        $pages = $pagesBuilder->build();

        $expectedContent = implode(PHP_EOL, [
            '<h1>Test header</h1>'
        ]);

        $this->assertArrayHasKey('_frontpage', $pages);
        $this->assertEquals($expectedContent, $pages['_frontpage']);
    }

}