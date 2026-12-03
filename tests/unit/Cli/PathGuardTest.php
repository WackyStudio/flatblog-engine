<?php

use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\PathGuard;
use WackyStudio\Flatblog\Tests\Doubles\SiteCopy;

class PathGuardTest extends PHPUnit\Framework\TestCase
{
    private $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = __DIR__ . '/../../temp/cli/guard';
        SiteCopy::remove($this->site);
        mkdir($this->site . '/pages/about', 0777, true);
        $this->site = realpath($this->site);
    }

    private function refused(PathGuard $guard, string $path): string
    {
        try {
            $guard->relative($path);
        } catch (CliError $e) {
            return $e->reason;
        }

        $this->fail("{$path} was accepted");
    }

    #[Test]
    public function paths_inside_the_site_come_back_site_relative()
    {
        $guard = new PathGuard($this->site);

        $this->assertSame('pages/about', $guard->relative('pages/about/'));
        $this->assertSame('pages/about/new/settings.yml', $guard->relative('./pages//about/new/settings.yml'));
        $this->assertSame('pages/about', $guard->relative($this->site . '/pages/about'));
        $this->assertSame('posts/*/*', $guard->relative('posts/*/*'));
        $this->assertSame('pages/about', $guard->relative('pages\\about'));
    }

    #[Test]
    public function climbing_out_absolute_paths_elsewhere_the_root_and_symlink_escapes_are_refused()
    {
        $guard = new PathGuard($this->site);
        symlink(sys_get_temp_dir(), $this->site . '/pages/escape');
        symlink($this->site . '/pages/about', $this->site . '/pages/inside');

        $this->assertSame('unsafe-path', $this->refused($guard, '../x'));
        $this->assertSame('unsafe-path', $this->refused($guard, 'pages/about/../../x'));
        $this->assertSame('unsafe-path', $this->refused($guard, 'pages/../pages/about'));
        $this->assertSame('unsafe-path', $this->refused($guard, '/etc/passwd'));
        $this->assertSame('unsafe-path', $this->refused($guard, $this->site . '-other/pages'));
        $this->assertSame('unsafe-path', $this->refused($guard, ''));
        $this->assertSame('unsafe-path', $this->refused($guard, '.'));
        $this->assertSame('unsafe-path', $this->refused($guard, $this->site));
        $this->assertSame('unsafe-path', $this->refused($guard, 'pages/escape'));
        $this->assertSame('unsafe-path', $this->refused($guard, 'pages/escape/new/settings.yml'));
        $this->assertSame('pages/inside/x', $guard->relative('pages/inside/x'), 'a symlink that stays inside is fine');
    }
}
