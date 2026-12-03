<?php

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Vite\ViteMode;
use WackyStudio\Flatblog\Vite\ViteTags;

class ViteTagsTest extends PHPUnit\Framework\TestCase
{
    const MANIFEST = [
        'resources/js/app.js' => [
            'file' => 'assets/app-A1.js',
            'isEntry' => true,
            'imports' => ['_shared-B2.js', '_vendor-C3.js'],
            'css' => ['assets/app-D4.css'],
        ],
        'resources/js/admin.js' => [
            'file' => 'assets/admin-E5.js',
            'isEntry' => true,
            'imports' => ['_shared-B2.js'],
        ],
        '_shared-B2.js' => [
            'file' => 'assets/shared-B2.js',
            'imports' => ['_vendor-C3.js'],
            'css' => ['assets/shared-F6.css'],
        ],
        '_vendor-C3.js' => [
            'file' => 'assets/vendor-C3.js',
            // A cycle must not loop.
            'imports' => ['_shared-B2.js'],
        ],
        'resources/css/style.css' => [
            'file' => 'assets/style-G7.css',
            'isEntry' => true,
        ],
    ];

    /** @var Filesystem */
    private $files;
    /** @var ViteMode */
    private $mode;
    /** @var array */
    private $settings = [];
    /** @var string[] */
    private $warnings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = new Filesystem(new InMemoryFilesystemAdapter());
        $this->mode = new ViteMode();
    }

    private function tags(...$entries): string
    {
        $tags = new ViteTags($this->files, $this->mode, function () {
            return $this->settings;
        });

        return $tags->tags(function ($message) {
            $this->warnings[] = $message;
        }, ...$entries);
    }

    private function manifest(array $manifest = self::MANIFEST, string $path = 'build/manifest.json')
    {
        $this->files->write($path, json_encode($manifest));
    }

    #[Test]
    public function a_js_entry_gets_its_css_the_css_of_its_imports_preloads_and_its_script()
    {
        $this->manifest();

        $this->assertSame(implode("\n", [
            '<link rel="stylesheet" href="/assets/app-D4.css">',
            '<link rel="stylesheet" href="/assets/shared-F6.css">',
            '<link rel="modulepreload" href="/assets/shared-B2.js">',
            '<link rel="modulepreload" href="/assets/vendor-C3.js">',
            '<script type="module" src="/assets/app-A1.js"></script>',
        ]), $this->tags('resources/js/app.js'));
        $this->assertSame([], $this->warnings);
    }

    #[Test]
    public function a_css_entry_gets_a_stylesheet_and_entries_share_tags_once()
    {
        $this->manifest();

        $this->assertSame(implode("\n", [
            '<link rel="stylesheet" href="/assets/style-G7.css">',
            '<link rel="stylesheet" href="/assets/shared-F6.css">',
            '<link rel="modulepreload" href="/assets/shared-B2.js">',
            '<link rel="modulepreload" href="/assets/vendor-C3.js">',
            '<script type="module" src="/assets/admin-E5.js"></script>',
        ]), $this->tags(['./resources/css/style.css', '/resources/js/admin.js', 'resources/js/admin.js']));
    }

    #[Test]
    public function a_missing_manifest_warns_and_prints_nothing()
    {
        $this->assertSame('', $this->tags('resources/js/app.js'));
        $this->assertSame(['Vite manifest build/manifest.json not found. Run `vite build` first; until then @vite() prints nothing.'], $this->warnings);
    }

    #[Test]
    public function an_entry_the_manifest_does_not_list_warns_and_the_others_still_print()
    {
        $this->manifest();

        $this->assertSame('<link rel="stylesheet" href="/assets/style-G7.css">', $this->tags('resources/js/missing.js', 'resources/css/style.css'));
        $this->assertSame(['Vite manifest build/manifest.json has no entry "resources/js/missing.js". Is it an input in vite.config?'], $this->warnings);
    }

    #[Test]
    public function a_broken_manifest_and_no_entries_warn()
    {
        $this->files->write('build/manifest.json', '{not json');

        $this->assertSame('', $this->tags('resources/js/app.js'));
        $this->assertSame('', $this->tags());
        $this->assertSame(['Vite manifest build/manifest.json is not valid JSON.', '@vite() was given no entries.'], $this->warnings);
    }

    #[Test]
    public function dev_mode_with_a_hot_file_uses_the_dev_server()
    {
        $this->manifest();
        $this->files->write('temp/hot', "http://localhost:5173/\n");
        $this->mode->set('dev');

        $this->assertSame(implode("\n", [
            '<script type="module" src="http://localhost:5173/@vite/client"></script>',
            '<link rel="stylesheet" href="http://localhost:5173/resources/css/style.css">',
            '<script type="module" src="http://localhost:5173/resources/js/app.js"></script>',
        ]), $this->tags(['./resources/css/style.css', 'resources/js/app.js']));
    }

    #[Test]
    public function the_hot_file_is_ignored_without_dev_mode()
    {
        $this->manifest();
        $this->files->write('temp/hot', 'http://localhost:5173');

        $this->assertSame('<link rel="stylesheet" href="/assets/style-G7.css">', $this->tags('resources/css/style.css'));

        $this->mode->set('build');
        $this->assertSame('<link rel="stylesheet" href="/assets/style-G7.css">', $this->tags('resources/css/style.css'));
    }

    #[Test]
    public function dev_mode_without_a_hot_file_uses_the_manifest()
    {
        $this->manifest();
        $this->mode->set('dev');

        $this->assertSame('<link rel="stylesheet" href="/assets/style-G7.css">', $this->tags('resources/css/style.css'));
    }

    #[Test]
    public function config_sets_manifest_base_and_hot_file()
    {
        $this->settings = ['manifest' => 'build/.vite/manifest.json', 'base' => 'https://cdn.example/site', 'hot-file' => 'temp/vite.hot'];
        $this->manifest(self::MANIFEST, 'build/.vite/manifest.json');
        $this->files->write('temp/hot', 'http://wrong.example');

        $this->assertSame('<link rel="stylesheet" href="https://cdn.example/site/assets/style-G7.css">', $this->tags('resources/css/style.css'));

        $this->files->write('temp/vite.hot', 'http://[::1]:5174');
        $this->mode->set('dev');
        $this->assertStringStartsWith('<script type="module" src="http://[::1]:5174/@vite/client">', $this->tags('resources/css/style.css'));
    }

    #[Test]
    public function urls_are_escaped()
    {
        $this->files->write('temp/hot', 'http://localhost:5173/?a="b"&c');
        $this->mode->set('dev');

        $this->assertStringContainsString('src="http://localhost:5173/?a=&quot;b&quot;&amp;c/@vite/client"', $this->tags('x.js'));
    }

    #[Test]
    public function mode_accepts_dev_build_or_nothing()
    {
        $mode = new ViteMode();
        $this->assertFalse($mode->allowsDevServer());
        $mode->set('dev');
        $this->assertTrue($mode->allowsDevServer());
        $mode->set(null);
        $this->assertSame('build', $mode->get());

        $this->expectException(InvalidArgumentException::class);
        $mode->set('production');
    }
}
