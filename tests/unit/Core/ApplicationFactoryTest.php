<?php
use Silly\Application;
use WackyStudio\Flatblog\Tests\Doubles\FakeCommand;
use WackyStudio\Flatblog\Core\ApplicationFactory;
use WackyStudio\Flatblog\Core\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use WackyStudio\Flatblog\Commands\Build;
use WackyStudio\Flatblog\Factories\PageEntityFactory;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Templates\TemplateRenderer;
use PHPUnit\Framework\Attributes\Test;
use duncan3dc\Laravel\BladeInstance;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Builders\ImageFolderBuilder;
use WackyStudio\Flatblog\Builders\MediaFolderBuilder;
use WackyStudio\Flatblog\Builders\PagesBuilder;
use WackyStudio\Flatblog\Builders\PostsBuilder;
use WackyStudio\Flatblog\Builders\SitemapBuilder;
use WackyStudio\Flatblog\Parsers\ContentParserManager;
use WackyStudio\Flatblog\Settings\SettingsParser;
use WackyStudio\Flatblog\Site\Site;

class ApplicationFactoryTest extends PHPUnit\Framework\TestCase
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
    public function create_an_instance_of_application()
    {
        $factory = new ApplicationFactory();

        $application = $factory->boot();

        $this->assertInstanceOf(Application::class, $application);
    }

    #[Test]
    public function set_current_working_directory()
    {
        $factory = new ApplicationFactory();

        $application = $factory->boot();
        $container = $application->getContainer();

        $this->assertEquals($container['CWD'], getcwd());

    }

    #[Test]
    public function set_dependencies()
    {
        $dependencies = function ($container) {
            $container[FakeCommand::class] = function($container){
                return new FakeCommand();
            };
        };

        $factory = new ApplicationFactory($dependencies);
        $application = $factory->boot();
        $container = $application->getContainer();

        $this->assertInstanceOf(FakeCommand::class, $container[FakeCommand::class]);
    }

    #[Test]
    public function stateless_services_are_shared_and_per_build_state_is_built_on_each_lookup()
    {
        $application = (new ApplicationFactory(require(__DIR__ . '/../../../src/dependencies.php')))->boot();
        $container = $application->getContainer();
        $container[Filesystem::class] = function () {
            return new Filesystem(new InMemoryFilesystemAdapter());
        };
        $container[Filesystem::class]->write('config.yml', 'site-domain: http://flatblog.dev');

        foreach (['config', BuildFileWriter::class, Builder::class, BuildRunner::class, RawEntityFactory::class, PageEntityFactory::class, SettingsParser::class, ContentParserManager::class, ImageFolderBuilder::class, SitemapBuilder::class, MediaFolderBuilder::class] as $id) {
            $this->assertSame($container[$id], $container[$id], $id);
        }

        foreach ([Site::class, PostsBuilder::class, PagesBuilder::class, TemplateRenderer::class, BladeInstance::class, 'markdownParser', Build::class] as $id) {
            $this->assertNotSame($container[$id], $container[$id], $id);
        }
    }
}
