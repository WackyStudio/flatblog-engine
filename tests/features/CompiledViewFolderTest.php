<?php
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Core\ApplicationFactory;
use WackyStudio\Flatblog\Core\Container;
use WackyStudio\Flatblog\Templates\CompiledViews;
use WackyStudio\Flatblog\Tests\Doubles\SiteCopy;

/**
 * Upgrading the engine needs no "delete temp/ once": compiled views live in a
 * folder per engine version, so views compiled by another engine are never used.
 */
class CompiledViewFolderTest extends PHPUnit\Framework\TestCase
{
    private $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = SiteCopy::make('compiled-view-folder');
    }

    protected function tearDown(): void
    {
        SiteCopy::remove($this->site);
        parent::tearDown();
    }

    #[Test]
    public function the_folder_is_named_after_the_engine_version()
    {
        $this->assertMatchesRegularExpression('#^temp/views-[0-9a-f]{12}$#', CompiledViews::forEngine());
        $this->assertSame(CompiledViews::folder('abc'), CompiledViews::folder('abc'));
        $this->assertNotSame(CompiledViews::folder('abc'), CompiledViews::folder('abd'));
    }

    #[Test]
    public function views_compiled_by_another_engine_version_are_not_used()
    {
        // The "old engine" compiles every view into its own folder ...
        $old = $this->container(CompiledViews::folder('old engine'));
        $old[BuildRunner::class]->run();
        $clean = file_get_contents($this->site . '/build/index.html');

        // ... and those compiled views go stale but look newer than the templates,
        // as views compiled by an older engine would.
        $compiled = glob($this->site . '/' . CompiledViews::folder('old engine') . '/*.php');
        $this->assertNotEmpty($compiled);
        foreach ($compiled as $file) {
            file_put_contents($file, 'STALE COMPILED VIEW');
            touch($file, time() + 60);
        }

        // The engine in use renders from the templates.
        $this->container(CompiledViews::forEngine())[BuildRunner::class]->run();

        $this->assertStringNotContainsString('STALE', file_get_contents($this->site . '/build/index.html'));
        $this->assertSame($clean, file_get_contents($this->site . '/build/index.html'));
    }

    private function container(string $compiledViewDirectory): Container
    {
        $container = (new ApplicationFactory(require(__DIR__ . '/../../src/dependencies.php')))->boot()->getContainer();
        $site = $this->site;
        $container['CWD'] = $container->factory(function () use ($site) {
            return $site;
        });
        $container['compiledViewDirectory'] = function () use ($compiledViewDirectory) {
            return $compiledViewDirectory;
        };

        return $container;
    }
}
