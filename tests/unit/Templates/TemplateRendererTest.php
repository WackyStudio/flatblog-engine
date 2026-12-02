<?php
use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Templates\TemplateRenderer;
use PHPUnit\Framework\Attributes\Test;

class TemplateRendererTest extends PHPUnit\Framework\TestCase
{

    private $viewPath;
    private $cachePath;
    /** @var  Filesystem */
    private $filesystem;

    protected function setUp(): void
    {
        parent::setUp();

        $localAdapter = new LocalFilesystemAdapter(__DIR__ . '/../../');
        $this->filesystem = new Filesystem($localAdapter);

        $this->filesystem->createDirectory('temp');

        $this->viewPath = __DIR__ . '/../../helpers/views';
        $this->cachePath = __DIR__ . '/../../temp';

    }
    
    protected function tearDown(): void
    {

        $this->filesystem->deleteDirectory('temp');
        parent::tearDown();
    }
    
    #[Test]
    public function it_renders_template_from_template_name_with_data()
    {
        $blade = new BladeInstance($this->viewPath, $this->cachePath);
        $config = Mockery::mock(Config::class)->shouldReceive('get')->with('someVar')->andReturn('test')->getMock();
        $renderer = new TemplateRenderer($blade, $config);

        $content = $renderer->render('test', [
            'test' => 'HELLO WORLD'
        ]);

        $this->assertEquals('<h1>HELLO WORLD - test</h1>', $content);
    
    }

}