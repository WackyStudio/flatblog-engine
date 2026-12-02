<?php
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Exceptions\UnknownMarkdownParserException;
use WackyStudio\Flatblog\Parsers\CommonMarkContentParser;
use WackyStudio\Flatblog\Parsers\MarkdownContentParser;

/**
 * One case per Markdown feature found in the Wave 5 corpus survey, plus the
 * Markdown Extra features the parser is configured for.
 */
class CommonMarkContentParserTest extends TestCase
{
    private function parse(string $markdown): string
    {
        return $this->app->getContainer()[CommonMarkContentParser::class]->parse($markdown);
    }

    public static function features(): array
    {
        return [
            'heading' => ['## test', '<h2>test</h2>'],
            'bullet list' => ["* one\n* two", "<ul>\n<li>one</li>\n<li>two</li>\n</ul>"],
            'numbered list' => ["1. one\n2. two", "<ol>\n<li>one</li>\n<li>two</li>\n</ol>"],
            'emphasis' => ['**bold** and *em*', '<p><strong>bold</strong> and <em>em</em></p>'],
            'intraword underscores stay' => ['snake_case_name', '<p>snake_case_name</p>'],
            'link' => ['[a](/b)', '<p><a href="/b">a</a></p>'],
            'image' => ['![alt](/i.png)', '<p><img src="/i.png" alt="alt" /></p>'],
            'inline html' => ['a <strong class="x">b</strong><br>c', '<p>a <strong class="x">b</strong><br>c</p>'],
            'html entities pass through as written' => ['a&#46;b &amp; c&nbsp;d', '<p>a&#46;b &amp; c&nbsp;d</p>'],
            'entity-obfuscated e-mail stays obfuscated' => [
                "* <a href='mailt&#111;&#58;a&#64;b.dk'>a&#64;b&#46;dk</a>",
                "<ul>\n<li><a href='mailt&#111;&#58;a&#64;b.dk'>a&#64;b&#46;dk</a></li>\n</ul>",
            ],
            'html comment' => ["* a\n\n<!-- * b -->", "<ul>\n<li>a</li>\n</ul>\n<!-- * b -->"],
            'raw html block, kept as is' => [
                "<ul>\n    <li><i class=\"mdi\"></i> one</a></li>\n</ul>",
                "<ul>\n    <li><i class=\"mdi\"></i> one</a></li>\n</ul>",
            ],
            'hard break with two spaces' => ["a  \nb", "<p>a<br />\nb</p>"],
            'soft break stays a newline' => ["a\nb", "<p>a\nb</p>"],
            'blockquote' => ['> quote', "<blockquote>\n<p>quote</p>\n</blockquote>"],
            'fenced code' => ["```php\n<?php echo 1;\n```", "<pre><code class=\"language-php\">&lt;?php echo 1;\n</code></pre>"],
            'strikethrough' => ['~~gone~~', '<p><del>gone</del></p>'],
            'single tildes stay text' => ['ca ~5 or ~10 min, a~b~c', '<p>ca ~5 or ~10 min, a~b~c</p>'],
            'heading attributes' => ['## Contact {#contact .lead}', '<h2 class="lead" id="contact">Contact</h2>'],
            'definition list' => ["Term\n: Definition", "<dl>\n<dt>Term</dt>\n<dd>Definition</dd>\n</dl>"],
            'angle-bracket autolink' => ['<https://a.example>', '<p><a href="https://a.example">https://a.example</a></p>'],
        ];
    }

    #[Test]
    #[DataProvider('features')]
    public function it_renders_each_surveyed_feature(string $markdown, string $html)
    {
        $this->assertSame($html, $this->parse($markdown));
    }

    #[Test]
    public function it_links_bare_urls_like_parsedown()
    {
        $this->assertSame(
            '<p>(see <a href="https://a.example/x_y">https://a.example/x_y</a>.)</p>',
            $this->parse('(see https://a.example/x_y.)')
        );
        $this->assertSame(
            '<p><a href="http://a.example/?q=1&amp;r=2">http://a.example/?q=1&amp;r=2</a></p>',
            $this->parse('http://a.example/?q=1&r=2')
        );
    }

    #[Test]
    public function it_does_not_link_emails_www_hosts_or_urls_inside_words_or_code()
    {
        $this->assertSame(
            '<p>mail a@b.dk, www.b.dk, xhttps://c.dk <code>https://d.dk</code></p>',
            $this->parse('mail a@b.dk, www.b.dk, xhttps://c.dk `https://d.dk`')
        );
    }

    #[Test]
    public function it_does_not_nest_a_link_when_a_url_is_the_link_text()
    {
        $this->assertSame(
            '<p><a href="https://a.example">https://a.example</a></p>',
            $this->parse('[https://a.example](https://a.example)')
        );
    }

    #[Test]
    public function it_merges_quotes_separated_by_blank_lines_into_one_blockquote()
    {
        $this->assertSame(
            "<blockquote>\n<p>a</p>\n<p>b</p>\n</blockquote>\n<p>para</p>\n<blockquote>\n<p>c</p>\n</blockquote>",
            $this->parse("> a\n\n> b\n\npara\n\n> c")
        );
    }

    #[Test]
    public function it_renders_tables_with_parsedown_alignment_styles()
    {
        $this->assertSame(
            "<table>\n<thead>\n<tr>\n<th>a</th>\n<th style=\"text-align: right;\">b</th>\n</tr>\n</thead>\n"
            . "<tbody>\n<tr>\n<td>1</td>\n<td style=\"text-align: right;\">2</td>\n</tr>\n</tbody>\n</table>",
            $this->parse("| a | b |\n|---|--:|\n| 1 | 2 |")
        );
    }

    #[Test]
    public function it_renders_footnote_bodies_as_html_not_escaped_text()
    {
        $html = $this->parse("a[^1]\n\n[^1]: The *note*.");

        $this->assertStringContainsString('<sup id="fnref:1"><a class="footnote-ref" href="#fn:1"', $html);
        $this->assertStringContainsString('<li class="footnote" id="fn:1" role="doc-endnote"><p>The <em>note</em>.', $html);
        $this->assertStringNotContainsString('&lt;p&gt;', $html);
    }

    #[Test]
    public function footnote_numbering_restarts_for_every_file()
    {
        $this->parse("a[^1]\n\n[^1]: one");

        $this->assertStringContainsString('href="#fn:1" role="doc-noteref">1</a>', $this->parse("b[^1]\n\n[^1]: two"));
    }

    /**
     * Known gaps, not used anywhere in the Wave 5 corpus: `markdown="1"` is
     * kept as a plain attribute and abbreviation definitions stay as text.
     * Sites that need them set `markdown: parsedown` in config.yml.
     */
    #[Test]
    public function markdown_extra_abbreviations_and_markdown_attribute_are_not_supported()
    {
        $this->assertSame("<div markdown=\"1\">\n*x*\n</div>", $this->parse("<div markdown=\"1\">\n*x*\n</div>"));
        $this->assertSame("<p>HTML</p>\n<p>*[HTML]: Hyper Text</p>", $this->parse("HTML\n\n*[HTML]: Hyper Text"));
    }

    private function useConfig(?string $configYml): void
    {
        $structure = $configYml === null ? [] : ['config.yml' => $configYml];
        $filesystem = $this->createFilesystem($structure);
        $this->app->getContainer()[Filesystem::class] = function () use ($filesystem) {
            return $filesystem;
        };
    }

    #[Test]
    public function commonmark_is_the_default_markdown_parser()
    {
        $this->useConfig('site-domain: http://flatblog.dev');

        $this->assertInstanceOf(CommonMarkContentParser::class, $this->app->getContainer()->get('markdownParser'));
    }

    #[Test]
    public function commonmark_is_used_when_there_is_no_config_file()
    {
        $this->useConfig(null);

        $this->assertInstanceOf(CommonMarkContentParser::class, $this->app->getContainer()->get('markdownParser'));
    }

    #[Test]
    public function config_can_choose_either_parser()
    {
        $this->useConfig('markdown: parsedown');
        $this->assertInstanceOf(MarkdownContentParser::class, $this->app->getContainer()->get('markdownParser'));

        $this->setUp();
        $this->useConfig('markdown: commonmark');
        $this->assertInstanceOf(CommonMarkContentParser::class, $this->app->getContainer()->get('markdownParser'));
    }

    #[Test]
    public function an_unknown_parser_name_fails_with_a_clear_message()
    {
        $this->useConfig('markdown: kramdown');

        $this->expectException(UnknownMarkdownParserException::class);
        $this->expectExceptionMessage('unknown markdown parser "kramdown"');
        $this->app->getContainer()->get('markdownParser');
    }

    #[Test]
    public function md_files_go_through_the_configured_markdown_parser()
    {
        $this->assertSame(['md' => 'markdownParser'], $this->app->getContainer()['contentParsers']);
    }
}
