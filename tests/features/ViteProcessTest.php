<?php

use PHPUnit\Framework\Attributes\Test;

/**
 * `@vite(...)` through the real CLI, on a copy of tests/fixtures/vite-site.
 * Dev-server URLs appear only with `--vite=dev` and a hot file; no Node needed.
 */
class ViteProcessTest extends PHPUnit\Framework\TestCase
{
    const MANIFEST = [
        'resources/assets/js/app.js' => ['file' => 'assets/app-A1.js', 'isEntry' => true, 'imports' => ['_shared-B2.js'], 'css' => ['assets/app-C3.css']],
        '_shared-B2.js' => ['file' => 'assets/shared-B2.js', 'css' => ['assets/shared-D4.css']],
        'resources/assets/css/style.css' => ['file' => 'assets/style-E5.css', 'isEntry' => true],
    ];

    const MANIFEST_TAGS = '    <link rel="stylesheet" href="/assets/style-E5.css">' . "\n"
        . '    <link rel="stylesheet" href="/assets/app-C3.css">' . "\n"
        . '    <link rel="stylesheet" href="/assets/shared-D4.css">' . "\n"
        . '    <link rel="modulepreload" href="/assets/shared-B2.js">' . "\n"
        . '    <script type="module" src="/assets/app-A1.js"></script>' . "\n";

    const DEV_TAGS = '    <script type="module" src="http://localhost:5173/@vite/client"></script>' . "\n"
        . '    <link rel="stylesheet" href="http://localhost:5173/resources/assets/css/style.css">' . "\n"
        . '    <script type="module" src="http://localhost:5173/resources/assets/js/app.js"></script>' . "\n";

    private $site;

    protected function setUp(): void
    {
        $this->site = sys_get_temp_dir() . '/flatblog-vite-' . bin2hex(random_bytes(4));
        exec('cp -R ' . escapeshellarg(realpath(__DIR__ . '/../fixtures/vite-site')) . ' ' . escapeshellarg($this->site));
        $this->site = realpath($this->site);
        @mkdir($this->site . '/temp');
        @mkdir($this->site . '/build');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->site));
    }

    private function withManifestAndHotFile()
    {
        file_put_contents($this->site . '/build/manifest.json', json_encode(self::MANIFEST));
        file_put_contents($this->site . '/temp/hot', "http://localhost:5173\n");
    }

    /**
     * @return array [exit code, stdout, stderr]
     */
    private function flatblog(array $arguments, string $stdin = '')
    {
        $process = proc_open(
            array_merge([PHP_BINARY, '-d', 'date.timezone=UTC', '-d', 'display_errors=1', realpath(__DIR__ . '/../../flatblog')], $arguments),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->site
        );
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    private function head(string $page = 'index.html'): string
    {
        $html = file_get_contents($this->site . '/build/' . $page);

        return substr($html, strpos($html, '</title>') + strlen("</title>\n"), strpos($html, '    <!-- Literal') - strpos($html, '</title>') - strlen("</title>\n"));
    }

    #[Test]
    public function a_plain_build_uses_the_manifest_even_with_a_hot_file()
    {
        $this->withManifestAndHotFile();

        [$exitCode, , $stderr] = $this->flatblog(['build', '-q']);

        $this->assertSame(0, $exitCode, $stderr);
        $this->assertSame(self::MANIFEST_TAGS, $this->head());
        $this->assertSame(self::MANIFEST_TAGS, $this->head('blog/news/hello-world/index.html'));
        $this->assertStringContainsString('<!-- Literal text, not the directive: http://localhost:5173/@vite/client -->', file_get_contents($this->site . '/build/index.html'));
    }

    #[Test]
    public function vite_build_uses_the_manifest_and_vite_dev_the_hot_file()
    {
        $this->withManifestAndHotFile();

        $this->assertSame(0, $this->flatblog(['build', '-q', '--vite=build'])[0]);
        $this->assertSame(self::MANIFEST_TAGS, $this->head());

        $this->assertSame(0, $this->flatblog(['build', '-q', '--vite=dev'])[0]);
        $this->assertSame(self::DEV_TAGS, $this->head());

        // Dev mode without a dev server falls back to the manifest.
        unlink($this->site . '/temp/hot');
        $this->assertSame(0, $this->flatblog(['build', '-q', '--vite=dev'])[0]);
        $this->assertSame(self::MANIFEST_TAGS, $this->head());
    }

    #[Test]
    public function an_unknown_vite_mode_is_an_error()
    {
        [$exitCode, , $stderr] = $this->flatblog(['build', '--vite=production']);

        $this->assertNotSame(0, $exitCode);
        $this->assertStringContainsString('--vite must be "dev" or "build", "production" given.', $stderr);
        $this->assertFileDoesNotExist($this->site . '/build/index.html');
    }

    #[Test]
    public function watch_uses_the_hot_file_only_with_vite_dev()
    {
        $this->withManifestAndHotFile();

        [$exitCode, $stdout, $stderr] = $this->flatblog(['watch', '--stdio'], "{\"v\":1,\"type\":\"build\"}\n");
        $this->assertSame(0, $exitCode, $stderr);
        $this->assertStringContainsString('"event":"BuildFinished"', $stdout);
        $this->assertSame(self::MANIFEST_TAGS, $this->head());

        [$exitCode, $stdout, $stderr] = $this->flatblog(['watch', '--stdio', '--vite=dev'], "{\"v\":1,\"type\":\"build\"}\n");
        $this->assertSame(0, $exitCode, $stderr);
        $this->assertStringContainsString('"event":"BuildFinished"', $stdout);
        $this->assertSame(self::DEV_TAGS, $this->head());
    }

    #[Test]
    public function a_missing_manifest_is_a_site_warning_that_strict_fails_on()
    {
        [$exitCode, $stdout] = $this->flatblog(['build', '--json']);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('{"v":1,"event":"DiagnosticRaised","severity":"warning","message":"Vite manifest build/manifest.json not found. Run `vite build` first; until then @vite() prints nothing.","location":"resources/views/layouts/base.blade.php","origin":"site","count":7,', $stdout);
        $this->assertSame("    \n", $this->head());

        [$exitCode, $stdout] = $this->flatblog(['build', '--json', '--strict']);
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('"event":"BuildFailed","reason":"strict"', $stdout);
    }
}
