<?php

use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\YamlLines;

class YamlLinesTest extends PHPUnit\Framework\TestCase
{
    const CONFIG = "site-domain: x\n# posts\nposts:\n  prefix: blog\n  templates:\n    single: posts.single\n    all-posts: posts.all\npages:\n  frontpage: home\n";

    #[Test]
    public function it_finds_nested_keys_by_indentation()
    {
        $this->assertSame(3, YamlLines::lineOf(self::CONFIG, ['posts']));
        $this->assertSame(7, YamlLines::lineOf(self::CONFIG, ['posts', 'templates', 'all-posts']));
        $this->assertSame(9, YamlLines::lineOf(self::CONFIG, ['pages', 'frontpage']));
        $this->assertNull(YamlLines::lineOf(self::CONFIG, ['pages', 'prefix']), 'prefix belongs to posts');
        $this->assertNull(YamlLines::lineOf(self::CONFIG, ['nope']));
        $this->assertSame(2, YamlLines::lineContaining(self::CONFIG, '# posts'));
    }

    #[Test]
    public function it_sets_one_top_level_line_and_keeps_everything_else()
    {
        $settings = "title: Hi\n# the hero\nimage: 'placeholder'\n@import(seo.yml)\nsidebar:\n  image: keep\n";

        $this->assertSame("title: Hi\n# the hero\nimage: /images/a.jpg\n@import(seo.yml)\nsidebar:\n  image: keep\n", YamlLines::setTopLevel($settings, 'image', '/images/a.jpg'));
        $this->assertSame($settings . "thumbnail: '/images/a b.jpg'\n", YamlLines::setTopLevel($settings, 'thumbnail', '/images/a b.jpg'));
        $this->assertSame("a: 1\r\nimage: x\r\n", YamlLines::setTopLevel("a: 1\r\nimage:\r\n", 'image', 'x'));
        $this->assertSame("'placeholder'", YamlLines::topLevelValue($settings, 'image'));

        $this->expectException(CliError::class);
        YamlLines::setTopLevel($settings, 'sidebar', 'x');
    }
}
