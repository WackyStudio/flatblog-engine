<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Watch\RestartRule;

class RestartRuleTest extends PHPUnit\Framework\TestCase
{
    private static $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = sys_get_temp_dir() . '/flatblog-restart-' . bin2hex(random_bytes(4));
        mkdir(self::$root . '/site/vendor/wackystudio', 0777, true);
        mkdir(self::$root . '/engine/src', 0777, true);
        // An engine installed from a path repository: a symlink in vendor/.
        symlink(self::$root . '/engine', self::$root . '/site/vendor/wackystudio/flatblog-engine');
        touch(self::$root . '/engine/src/Site.php');
    }

    public static function tearDownAfterClass(): void
    {
        exec('rm -rf ' . escapeshellarg(self::$root));
    }

    private function rule(): RestartRule
    {
        return new RestartRule(self::$root . '/site', self::$root . '/engine');
    }

    public static function paths(): array
    {
        return [
            'site config' => ['config.yml', true],
            'site config, dot slash' => ['./config.yml', true],
            'site composer.lock' => ['composer.lock', true],
            'vendor file' => ['vendor/autoload.php', true],
            'vendor itself' => ['vendor', true],
            'post body' => ['posts/News/launch/launch.md', false],
            'template' => ['resources/views/page.blade.php', false],
            'nested config.yml' => ['pages/about/config.yml', false],
            'vendor-ish name' => ['vendors/x.php', false],
            'composer.json of the site' => ['composer.json', false],
            'windows separators' => ['vendor\\autoload.php', true],
            'escaping the site' => ['posts/../config.yml', true],
        ];
    }

    #[Test]
    #[DataProvider('paths')]
    public function site_relative_paths(string $path, bool $restart)
    {
        $this->assertSame($restart, $this->rule()->requiresRestart($path));
    }

    #[Test]
    public function absolute_paths_in_the_site_and_the_engine()
    {
        $rule = $this->rule();

        $this->assertTrue($rule->requiresRestart(self::$root . '/site/config.yml'));
        $this->assertFalse($rule->requiresRestart(self::$root . '/site/pages/about/about.md'));
        $this->assertTrue($rule->requiresRestart(self::$root . '/engine/src/Site.php'));
        $this->assertTrue($rule->requiresRestart(self::$root . '/engine/src/Deleted.php'), 'A deleted engine file');
        $this->assertTrue($rule->requiresRestart(self::$root . '/engine/flatblog'));
        $this->assertFalse($rule->requiresRestart(self::$root . '/engine/tests/x.php'));
        $this->assertFalse($rule->requiresRestart('/somewhere/else/config.yml'));
    }

    #[Test]
    public function the_engine_through_the_vendor_symlink_or_its_real_path()
    {
        $rule = new RestartRule(self::$root . '/site', self::$root . '/site/vendor/wackystudio/flatblog-engine');

        $this->assertTrue($rule->requiresRestart(self::$root . '/engine/src/Site.php'));
    }

    #[Test]
    public function it_returns_the_paths_that_require_a_restart_as_given()
    {
        $this->assertSame(
            ['./config.yml', 'vendor/x'],
            $this->rule()->pathsRequiringRestart(['posts/a/a.md', './config.yml', 'vendor/x'])
        );
    }
}
