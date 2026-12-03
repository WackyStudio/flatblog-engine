<?php

use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\ApplicationTester;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Images\ImagePipeline;
use WackyStudio\Flatblog\Images\VariantCache;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;
use WackyStudio\Flatblog\Tests\Doubles\FakeImageDriver;

/**
 * Whole builds (`flatblog build --json`, in-process, in-memory site) with and
 * without `images:` in config.yml.
 */
class ImagePipelineBuildTest extends TestCase
{
    private $siteRoot;
    private $cache;
    /**
     * @var FakeImageDriver
     */
    private $driver;
    private $configured;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siteRoot = realpath(__DIR__ . '/../helpers/images-site');
        if (!is_dir(__DIR__ . '/../temp/images-site')) {
            mkdir(__DIR__ . '/../temp/images-site', 0777, true);
        }
        $this->cache = realpath(__DIR__ . '/../temp/images-site');
        $this->driver = new FakeImageDriver();
    }

    private function site(array $images, string $template = 'gallery', array $extraImages = [])
    {
        $config = [
            'site-domain: http://flatblog.test',
            'pages:',
            '   frontpage: home',
            'posts:',
            '   prefix: blog',
            '   templates:',
            '       single: empty',
            '       all-posts: empty',
            '       single-category: empty',
            '       all-categories: empty',
            '   paginate-lists-at: 5',
        ];

        if ($images !== []) {
            $config = array_merge($config, explode("\n", rtrim(\Symfony\Component\Yaml\Yaml::dump(['images' => $images['images']], 3, 2))));
        }

        return $this->createFilesystem([
            'config.yml' => implode(PHP_EOL, $config),
            'pages' => [
                'home' => [
                    'settings.yml' => "template: {$template}\nheader: Home",
                    'images' => [
                        'hero.jpg' => FakeImageDriver::png(1600, 900),
                        'logo.svg' => '<svg/>',
                    ] + $extraImages,
                ],
            ],
            'posts' => [
                'News' => [
                    'launch' => [
                        'settings.yml' => implode(PHP_EOL, [
                            'title: Launch', 'summary: s', 'image: x.png', 'content: Hello', 'date: "2020-01-01"',
                            'alt: a', 'featured_post: false', 'seo_title: t', 'seo_description: d', 'seo_keywords: k',
                            'fb_url: f', 'header_image: h', 'thumbnail: t', 'header: Launch',
                        ]),
                        'images' => ['launch.png' => FakeImageDriver::png(1000, 500)],
                    ],
                ],
            ],
        ]);
    }

    /**
     * @return array [exit code, events]
     */
    private function build(Filesystem $filesystem, array $options = ['--json' => true])
    {
        // Later builds in the same application run as in one watch process.
        if ($this->configured !== $this->app) {
            $this->configure($filesystem);
            $this->configured = $this->app;
        }

        $tester = new ApplicationTester($this->app);
        $exitCode = $tester->run(['command' => 'build'] + $options, ['verbosity' => OutputInterface::VERBOSITY_NORMAL, 'decorated' => false, 'capture_stderr_separately' => true]);

        $events = array_map(function ($line) {
            return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }, explode("\n", rtrim($tester->getDisplay(), "\n")));

        return [$exitCode, $events];
    }

    private function configure(Filesystem $filesystem)
    {
        $container = $this->app->getContainer();
        $container[Filesystem::class] = function () use ($filesystem) {
            return $filesystem;
        };
        $container[BladeInstance::class] = $container->factory(function () {
            return new BladeInstance($this->siteRoot . '/resources/views', $this->cache, new LegacyBladeDirectives());
        });
        $container[BuildDiagnostics::class] = function () {
            return new BuildDiagnostics($this->siteRoot, $this->cache);
        };
        $container[ImagePipeline::class] = function ($container) {
            return new ImagePipeline($container[Filesystem::class], $container['config'], [$this->driver], new VariantCache($container[Filesystem::class]), $container[BuildDiagnostics::class]);
        };

        $app = $this->app;
        require __DIR__ . '/../../src/commands.php';
        $app->setAutoExit(false);
        $app->setCatchExceptions(false);
    }

    private function select(array $events, string $name): array
    {
        return array_values(array_filter($events, function ($event) use ($name) {
            return $event['event'] === $name;
        }));
    }

    private function written(array $events): array
    {
        $paths = array_column($this->select($events, 'FileWritten'), 'path');
        sort($paths);

        return $paths;
    }

    #[Test]
    public function variants_are_made_staged_and_offered_to_templates()
    {
        $filesystem = $this->site(['images' => ['widths' => [480, 960], 'formats' => ['webp']]]);

        [$exitCode, $events] = $this->build($filesystem);

        $this->assertSame(0, $exitCode);
        $this->assertSame([
            'images/hero-480w.jpg', 'images/hero-480w.jpg.webp', 'images/hero-960w.jpg', 'images/hero-960w.jpg.webp', 'images/hero.jpg', 'images/hero.jpg.webp',
            'images/launch-480w.png', 'images/launch-480w.png.webp', 'images/launch-960w.png', 'images/launch-960w.png.webp', 'images/launch.png', 'images/launch.png.webp',
            'images/logo.svg',
        ], array_values(array_filter($this->written($events), function ($path) {
            return strpos($path, 'images/') === 0;
        })));
        $this->assertSame('jpeg 480 q80 o1 from ' . md5(FakeImageDriver::png(1600, 900)), $filesystem->read('build/images/hero-480w.jpg'));

        $html = $filesystem->read('build/index.html');
        $this->assertStringContainsString('srcset="/images/hero-480w.jpg.webp 480w, /images/hero-960w.jpg.webp 960w, /images/hero.jpg.webp 1600w"', $html);
        $this->assertStringContainsString('srcset="/images/hero-480w.jpg 480w, /images/hero-960w.jpg 960w, /images/hero.jpg 1600w"', $html);

        $processed = $this->select($events, 'ImageProcessed');
        // Posts' images come first, each original followed by its variants.
        $this->assertSame(['source' => 'posts/News/launch/images/launch.png', 'path' => 'images/launch.png'], array_diff_key($processed[0], ['v' => 1, 'event' => 1]));
        $this->assertSame(['source' => 'posts/News/launch/images/launch.png', 'path' => 'images/launch-480w.png', 'variant' => ['width' => 480, 'format' => 'png', 'cached' => false]], array_diff_key($processed[1], ['v' => 1, 'event' => 1]));
        $this->assertSame(10, $this->driver->encoded());
        $this->assertSame(2, count($this->driver->calls), 'One decode per image');
    }

    #[Test]
    public function a_second_full_build_processes_and_writes_no_image()
    {
        $filesystem = $this->site(['images' => ['widths' => [480, 960], 'formats' => ['webp']]]);
        $this->build($filesystem);
        $this->driver->calls = [];

        [$exitCode, $events] = $this->build($filesystem);

        $this->assertSame(0, $exitCode);
        $this->assertSame(0, $this->driver->encoded(), 'Every variant came from the cache');
        $this->assertSame([], $this->written($events));
        $variants = array_column(array_filter($this->select($events, 'ImageProcessed'), function ($event) {
            return isset($event['variant']);
        }), 'variant');
        $this->assertCount(10, $variants);
        $this->assertSame([true], array_values(array_unique(array_column($variants, 'cached'))));

        // A changed option: the old variants leave the cache and build/.
        $filesystem->write('config.yml', $this->site(['images' => ['widths' => [480], 'formats' => ['webp']]])->read('config.yml'));
        $this->app = (new \WackyStudio\Flatblog\Core\ApplicationFactory(require(__DIR__ . '/../../src/dependencies.php')))->boot();
        [, $events] = $this->build($filesystem);

        $deleted = array_column($this->select($events, 'FileDeleted'), 'path');
        sort($deleted);
        $this->assertSame(['images/hero-960w.jpg', 'images/hero-960w.jpg.webp', 'images/launch-960w.png', 'images/launch-960w.png.webp'], $deleted);
        $this->assertSame(0, $this->driver->encoded(), 'The 480 and full-size variants were cached');
        $index = json_decode($filesystem->read(VariantCache::INDEX), true);
        $this->assertCount(6, $index);
        $this->assertCount(6, array_filter(iterator_to_array($filesystem->listContents('temp/images', true)), function ($item) {
            return $item->isFile() && basename($item->path()) !== 'index.json';
        }), 'Pruned to what the build uses');
    }

    #[Test]
    public function without_an_images_key_images_are_copied_as_before()
    {
        $filesystem = $this->site([], 'plain', [
            'UPPER.JPG' => 'upper',
            'photo.jpeg' => 'jpeg',
            'new.avif' => 'avif',
        ]);

        [$exitCode, $events] = $this->build($filesystem);

        $this->assertSame(0, $exitCode);
        $this->assertSame(['images/hero.jpg', 'images/launch.png', 'images/logo.svg'], array_values(array_filter($this->written($events), function ($path) {
            return strpos($path, 'images/') === 0;
        })), 'Case-sensitive, no jpeg or avif');
        $this->assertStringContainsString('not shared', $filesystem->read('build/index.html'));
        foreach ($this->select($events, 'ImageProcessed') as $event) {
            $this->assertSame(['v', 'event', 'source', 'path'], array_keys($event));
        }
        $this->assertFalse($filesystem->directoryExists('temp/images'));
        $this->assertSame([], $this->driver->calls);
    }

    #[Test]
    public function an_empty_images_key_copies_every_image_extension()
    {
        $filesystem = $this->site(['images' => null], 'plain', ['UPPER.JPG' => 'upper', 'photo.jpeg' => 'jpeg', 'new.avif' => 'avif']);

        [, $events] = $this->build($filesystem);

        $this->assertSame([
            'images/UPPER.JPG', 'images/hero.jpg', 'images/launch.png', 'images/logo.svg', 'images/new.avif', 'images/photo.jpeg',
        ], array_values(array_filter($this->written($events), function ($path) {
            return strpos($path, 'images/') === 0;
        })));
        $this->assertStringContainsString('shared', $filesystem->read('build/index.html'));
        $this->assertFalse($filesystem->directoryExists('temp/images'), 'No variants, no cache');
    }

    #[Test]
    public function without_gd_or_imagick_images_are_copied_with_an_engine_warning()
    {
        $this->driver->isAvailable = false;
        $filesystem = $this->site(['images' => ['widths' => [480]]]);

        [$exitCode, $events] = $this->build($filesystem, ['--json' => true, '--strict' => true]);

        $this->assertSame(0, $exitCode, '--strict fails only on site issues');
        $this->assertContains('images/hero.jpg', $this->written($events));
        $this->assertStringContainsString('srcset="/images/hero.jpg"', $filesystem->read('build/index.html'));
        $diagnostics = $this->select($events, 'DiagnosticRaised');
        $this->assertSame([[
            'v' => 1,
            'event' => 'DiagnosticRaised',
            'severity' => 'warning',
            'message' => 'images: widths and formats need the gd or imagick PHP extension; images are copied without variants',
            'location' => 'config.yml',
            'origin' => 'engine',
            'count' => 1,
            'pages' => [],
        ]], $diagnostics);
    }

    #[Test]
    public function a_dropped_duplicate_is_reported_only_when_its_content_differs()
    {
        $filesystem = $this->site([], 'plain');
        $filesystem->write('posts/News/launch/images/hero.jpg', 'another picture');
        $filesystem->write('posts/News/launch/images/logo.svg', '<svg/>');

        [$exitCode, $events] = $this->build($filesystem);

        $this->assertSame(0, $exitCode);
        $this->assertSame('another picture', $filesystem->read('build/images/hero.jpg'), 'Posts come first, and the first still wins');
        $diagnostics = $this->select($events, 'DiagnosticRaised');
        $this->assertCount(1, $diagnostics, 'The identical logo.svg is not reported');
        $this->assertSame('image not copied: build/images/hero.jpg is already posts/News/launch/images/hero.jpg, which has the same name (images.nested in config.yml keeps both)', $diagnostics[0]['message']);
        $this->assertSame('pages/home/images/hero.jpg', $diagnostics[0]['location']);
        $this->assertSame('site', $diagnostics[0]['origin']);
        $this->assertCount(3, $this->select($events, 'ImageProcessed'), 'Still one event per image copied');
    }

    #[Test]
    public function nested_paths_keep_both_duplicates()
    {
        $filesystem = $this->site(['images' => ['nested' => true]], 'plain');
        $filesystem->write('posts/News/launch/images/hero.jpg', 'another picture');

        [, $events] = $this->build($filesystem);

        $this->assertSame([], $this->select($events, 'DiagnosticRaised'));
        $this->assertSame('another picture', $filesystem->read('build/images/posts/News/launch/hero.jpg'));
        $this->assertSame(FakeImageDriver::png(1600, 900), $filesystem->read('build/images/pages/home/hero.jpg'));
    }
}
