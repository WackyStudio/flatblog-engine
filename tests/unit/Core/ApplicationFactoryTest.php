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
    public function only_config_is_shared_and_every_other_service_is_built_on_each_lookup()
    {
        $application = (new ApplicationFactory(require(__DIR__ . '/../../../src/dependencies.php')))->boot();
        $container = $application->getContainer();
        $container[Filesystem::class] = function () {
            return new Filesystem(new InMemoryFilesystemAdapter());
        };
        $container[Filesystem::class]->write('config.yml', 'site-domain: http://flatblog.dev');

        $this->assertSame($container['config'], $container['config']);

        foreach ([BuildFileWriter::class, RawEntityFactory::class, PageEntityFactory::class, TemplateRenderer::class, Build::class] as $id) {
            $this->assertNotSame($container[$id], $container[$id], $id);
        }
    }
}
