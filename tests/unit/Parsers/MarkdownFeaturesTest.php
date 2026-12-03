<?php

use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Parsers\CommonMarkContentParser;

/**
 * CommonMark features docs/markdown.md promises beyond ParsedownCompatTest.
 */
class MarkdownFeaturesTest extends TestCase
{
    private function parse(string $markdown): string
    {
        $this->app->getContainer()[Filesystem::class] = function () {
            return $this->createFilesystem([]);
        };

        return $this->app->getContainer()[CommonMarkContentParser::class]->parse($markdown);
    }

    #[Test]
    public function attributes_set_ids_and_classes()
    {
        $this->assertSame('<h2 class="highlight" id="prices">Prices</h2>', $this->parse('## Prices {#prices .highlight}'));
    }

    #[Test]
    public function description_lists_are_supported()
    {
        $this->assertSame("<dl>\n<dt>Term</dt>\n<dd>Definition</dd>\n</dl>", $this->parse("Term\n: Definition"));
    }

    #[Test]
    public function raw_html_and_every_link_scheme_pass_through()
    {
        $this->assertSame('<p><span class="x">a</span> <a href="javascript:void(0)">b</a></p>', $this->parse('<span class="x">a</span> [b](javascript:void(0))'));
        $this->assertSame('<div class="box">raw</div>', $this->parse('<div class="box">raw</div>'));
    }

    #[Test]
    public function markdown_directly_inside_an_html_block_stays_raw_until_a_blank_line()
    {
        $this->assertSame("<div>\n*raw*\n</div>", $this->parse("<div>\n*raw*\n</div>"));
        $this->assertSame("<div>\n<p><em>parsed</em></p>\n</div>", $this->parse("<div>\n\n*parsed*\n\n</div>"));
    }

    #[Test]
    public function strikethrough_needs_two_tildes_and_output_has_no_trailing_newline()
    {
        $this->assertSame('<p><del>gone</del> ~kept~</p>', $this->parse('~~gone~~ ~kept~'));
    }
}
