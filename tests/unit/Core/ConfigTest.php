<?php
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Core\ApplicationFactory;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Exceptions\NoValueMatchedGivenConfigKeysException;

class ConfigTest extends TestCase
{

    public function setUp()
    {
        parent::setUp();
    }

    public function tearDown()
    {
        parent::tearDown();
    }

    /**
     * @test
     */
    public function it_parses_config_file()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $config = new Config($fileSystem);

        $this->assertEquals([
            'site-domain' => 'http://flatblog.dev',
            'posts' => [
                'prefix' => 'blog',
                'templates' => [
                    'single'=> 'single-post',
                    'all-posts' => 'all-posts',
                    'single-category' => 'single-category',
                    'all-categories' => 'all-categories',
                ],
                'disqus' => [
                    'shortname' => 'YOUR_SHORT_NAME',
                ],
                'paginate-lists-at' => 5
            ]
        ], $config->all());
    }

    /**
    *@test
    */
    public function it_gets_config_values_by_dot_notations()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts([
            'config.yml' => implode(PHP_EOL,[
                'parent:',
                '   child:',
                '       subChild:',
                '           nested: test'
            ])
        ]);
        $config = new Config($fileSystem);

        $this->assertEquals('test', $config->get('parent.child.subChild.nested'));
    }

    /**
    *@test
    */
    public function it_returns_null_if_no_value_are_found_for_keys()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts([
            'config.yml' => implode(PHP_EOL,[
                'parent:',
                '   child:',
                '       subChild:',
                '           nested: test'
            ])
        ]);
        $config = new Config($fileSystem);

        $this->assertNull($config->get('this.does.not.exits'));
    }

    /**
     * @test
     */
    public function it_does_not_share_values_between_instances_with_different_filesystems()
    {
        $first = new Config($this->createVirtualFilesystemForPosts([
            'config.yml' => 'posts:' . PHP_EOL . '   prefix: blog'
        ]));
        $second = new Config($this->createVirtualFilesystemForPosts([
            'config.yml' => 'posts:' . PHP_EOL . '   prefix: news'
        ]));

        $this->assertEquals('blog', $first->get('posts.prefix'));
        $this->assertEquals('news', $second->get('posts.prefix'));
    }

    /**
     * @test
     */
    public function it_is_registered_once_per_container_with_parsed_config_file()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $this->app->getContainer()[Filesystem::class] = function () use ($fileSystem) {
            return $fileSystem;
        };

        $config = $this->app->getContainer()['config'];

        $this->assertInstanceOf(Config::class, $config);
        $this->assertSame($config, $this->app->getContainer()['config']);
        $this->assertEquals('blog', $config->get('posts.prefix'));
    }

    /**
     * @test
     */
    public function it_does_not_share_config_between_containers()
    {
        $firstApp = (new ApplicationFactory(require(__DIR__ . '/../../../src/dependencies.php')))->boot();
        $secondApp = (new ApplicationFactory(require(__DIR__ . '/../../../src/dependencies.php')))->boot();
        $firstFileSystem = $this->createVirtualFilesystemForPosts([
            'config.yml' => 'posts:' . PHP_EOL . '   prefix: blog'
        ]);
        $secondFileSystem = $this->createVirtualFilesystemForPosts([
            'config.yml' => 'posts:' . PHP_EOL . '   prefix: news'
        ]);
        $firstApp->getContainer()[Filesystem::class] = function () use ($firstFileSystem) {
            return $firstFileSystem;
        };
        $secondApp->getContainer()[Filesystem::class] = function () use ($secondFileSystem) {
            return $secondFileSystem;
        };

        $this->assertEquals('blog', $firstApp->getContainer()['config']->get('posts.prefix'));
        $this->assertEquals('news', $secondApp->getContainer()['config']->get('posts.prefix'));
    }

}