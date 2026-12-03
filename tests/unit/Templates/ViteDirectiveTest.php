<?php

use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;
use WackyStudio\Flatblog\Templates\ViteDirective;
use WackyStudio\Flatblog\Vite\ViteMode;
use WackyStudio\Flatblog\Vite\ViteTags;

class ViteDirectiveTest extends PHPUnit\Framework\TestCase
{
    /**
     * The scaffold's hand-written dev block: `@vite` here is text, not the directive.
     */
    const SCAFFOLD = "\t\t<!-- Development mode: Use Vite dev server -->\n"
        . "\t\t<script type=\"module\" src=\"http://localhost:5173/@vite/client\"></script>\n"
        . "\t\t<script type=\"module\" src=\"http://localhost:5173/resources/assets/css/style.css\"></script>\n";

    private $views;
    private $cache;
    /** @var Filesystem */
    private $files;
    /** @var ViteMode */
    private $mode;

    protected function setUp(): void
    {
        parent::setUp();

        $this->views = sys_get_temp_dir() . '/flatblog-vite-directive-' . bin2hex(random_bytes(4));
        mkdir($this->views);
        $this->views = realpath($this->views);
        $this->cache = $this->views . '/cache';
        $this->files = new Filesystem(new InMemoryFilesystemAdapter());
        $this->files->write('build/manifest.json', json_encode([
            'resources/js/app.js' => ['file' => 'assets/app-1.js', 'css' => ['assets/app-2.css']],
        ]));
        $this->mode = new ViteMode();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->views));

        parent::tearDown();
    }

    private function blade(bool $withVite = true): BladeInstance
    {
        $blade = new BladeInstance($this->views, $this->cache, new LegacyBladeDirectives($withVite ? new ViteDirective() : null));
        $blade->share(ViteDirective::SHARED, new ViteTags($this->files, $this->mode, function () {
            return [];
        }));

        return $blade;
    }

    private function render($template, bool $withVite = true)
    {
        file_put_contents($this->views . '/test.blade.php', $template);

        return $this->blade($withVite)->render('test');
    }

    #[Test]
    public function at_vite_that_is_not_the_directive_renders_exactly_as_without_it()
    {
        $templates = [
            self::SCAFFOLD,
            '@vite',
            '@vite (\'resources/js/app.js\')',
            '@viteReactRefresh @vite.svg @vite-plugin',
            '@@vite(\'resources/js/app.js\')',
            'mail@vite(\'x\') {"@vite": 1}',
        ];

        foreach ($templates as $template) {
            $without = $this->render($template, false);
            exec('rm -rf ' . escapeshellarg($this->cache));
            $this->assertSame($without, $this->render($template), $template);
            exec('rm -rf ' . escapeshellarg($this->cache));
        }

        $this->assertSame("<head>\n" . self::SCAFFOLD, $this->render("<head>\n" . self::SCAFFOLD));
        $this->assertSame('@vite(\'resources/js/app.js\')', $this->render('@@vite(\'resources/js/app.js\')'));
    }

    #[Test]
    public function the_directive_prints_manifest_tags_indented_and_keeps_the_newline()
    {
        $this->assertSame(
            "<head>\n    <link rel=\"stylesheet\" href=\"/assets/app-2.css\">\n    <script type=\"module\" src=\"/assets/app-1.js\"></script>\n</head>",
            $this->render("<head>\n    @vite(['resources/js/app.js'])\n</head>")
        );
        $this->assertSame('a <link rel="stylesheet" href="/assets/app-2.css">' . "\n" . '<script type="module" src="/assets/app-1.js"></script> b', $this->render("a @vite('resources/js/app.js') b"));
    }

    #[Test]
    public function expressions_with_parentheses_and_variables_work()
    {
        $this->files->write('build/manifest.json', json_encode([
            'resources/js/app.js' => ['file' => 'assets/app-1.js'],
            'resources/js/a(b).js' => ['file' => 'assets/ab-3.js'],
        ]));
        file_put_contents($this->views . '/test.blade.php', "@vite(\$entries)|@vite(strtolower('RESOURCES/JS/APP.JS'), \"resources/js/a(b).js\")");

        $this->assertSame(
            '<script type="module" src="/assets/app-1.js"></script>|<script type="module" src="/assets/app-1.js"></script>' . "\n" . '<script type="module" src="/assets/ab-3.js"></script>',
            $this->blade()->render('test', ['entries' => 'resources/js/app.js'])
        );
    }

    #[Test]
    public function tags_are_worked_out_at_render_time_not_compiled_in()
    {
        $this->files->write('temp/hot', 'http://localhost:5173');
        file_put_contents($this->views . '/test.blade.php', "@vite('resources/js/app.js')");

        $this->assertStringContainsString('/assets/app-1.js', $this->blade()->render('test'));

        // Same compiled view, now in dev mode.
        $this->mode->set('dev');
        $this->assertStringContainsString('http://localhost:5173/@vite/client', $this->blade()->render('test'));

        // And a new manifest after `vite build`.
        $this->mode->set('build');
        $this->files->write('build/manifest.json', json_encode(['resources/js/app.js' => ['file' => 'assets/app-9.js']]));
        $this->assertSame('<script type="module" src="/assets/app-9.js"></script>', $this->blade()->render('test'));
    }

    #[Test]
    public function problems_are_site_warnings_in_the_template_that_used_the_directive()
    {
        file_put_contents($this->views . '/test.blade.php', "@vite('resources/js/nope.js')@vite()");
        $diagnostics = new BuildDiagnostics(dirname($this->views), $this->cache);

        // PHPUnit lowers error_reporting while a test runs; a real build reports everything.
        $errorReporting = error_reporting(E_ALL);
        try {
            $html = $diagnostics->during('page/', function () {
                return $this->blade()->render('test');
            });
        } finally {
            error_reporting($errorReporting);
        }

        $this->assertSame('', $html);
        $entries = $diagnostics->entries();
        $this->assertCount(2, $entries);
        $this->assertSame(E_USER_WARNING, $entries[0]['severity']);
        $this->assertSame('Vite manifest build/manifest.json has no entry "resources/js/nope.js". Is it an input in vite.config?', $entries[0]['message']);
        $this->assertSame(basename($this->views) . '/test.blade.php', $entries[0]['location']);
        $this->assertTrue($entries[0]['site']);
        $this->assertSame('@vite() was given no entries.', $entries[1]['message']);
    }
}
