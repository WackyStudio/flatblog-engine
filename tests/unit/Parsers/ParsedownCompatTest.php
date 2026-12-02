<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Parsers\CommonMarkContentParser;
use WackyStudio\Flatblog\Parsers\MarkdownContentParser;

/**
 * ParsedownCompatExtension, checked against the real ParsedownExtra: for each
 * input, CommonMark must render exactly what Parsedown rendered.
 */
class ParsedownCompatTest extends TestCase
{
    private function commonMark(string $markdown): string
    {
        return $this->app->getContainer()[CommonMarkContentParser::class]->parse($markdown);
    }

    private function parsedown(string $markdown): string
    {
        return $this->app->getContainer()[MarkdownContentParser::class]->parse($markdown);
    }

    public static function sameAsParsedown(): array
    {
        $cases = [
            // Emphasis CommonMark's flanking rules reject.
            '** Flatblog might be for you then**',
            '**x **',
            '** x **',
            '*x *',
            '_ x_',
            '__ x__',
            '2 * 3 * 4',
            'x ** y ** z',
            '** a** ** b**',
            "** x\ny**",
            '* item **bold **',
            '**æ **ø',
            '** a *b* c**',
            '** a <b>c</b> b**',
            '** a [l](/u) b**',
            '~~x~~ ** y**',
            '*a *b* c*',
            '_a_b_',
            // Emphasis both already agreed on.
            '**bold** and *em*',
            '\*x\*',
            '\*\*x\*\*',
            'snake_case_name',
            '__x__',
            '_x_',
            'a ** b',
            'foo*bar*baz',
            'foo**bar**baz',
            'foo_bar_baz',
            '**foo*',
            '**a** **b**',
            '*(a)*',
            '__init__',
            'my_var and _x_',
            'x **a*[l](/u) * y',
            'x **b*_\* y',
            // Code blocks.
            "```php\n<?php echo 1;\n```",
            "```\na\n\n\nb\n```",
            "```\na\n   \n\t\nb\n```",
            "```\n\n\na\n```",
            "```\na\n\n\n```",
            "```\n\n```",
            "    a\n\n\n    b",
            "    a\n      \n    b",
            "x\n\n    a\n\n\n\ny",
            "> ```\n> q\n> ```",
            "* x\n\n  ```\n  c\n  ```",
            // Link destinations as written.
            '[a](/procedurer/skylning-af-kateter/")',
            '[a](/æble)',
            '[a](/%C3%A6)',
            '![i](/billede-æ.png)',
            '[a](https://x.dk/sø?q=æ#ø)',
            '[a](/a?x=1&y=2)',
            '[a](/x "t")',
            '[a [b]](/u)',
            ']] [a](/u) ]',
            '[*a*](/u "t") b',
            // HTML right after a quote.
            "> a\n<!-- c -->",
        ];

        return array_combine($cases, array_map(function ($case) {
            return [$case];
        }, $cases));
    }

    #[Test]
    #[DataProvider('sameAsParsedown')]
    public function it_renders_what_parsedown_rendered(string $markdown)
    {
        $this->assertSame($this->parsedown($markdown), $this->commonMark($markdown));
    }

    /**
     * Parsedown kept the HTML inside the last item; only the whitespace
     * before `</li>` differs, which the golden HTML normalizer ignores.
     */
    #[Test]
    public function html_right_after_a_list_stays_in_the_last_item()
    {
        $this->assertSame("<ul>\n<li>a</li>\n<li>b\n<!-- c -->\n</li>\n</ul>", $this->commonMark("* a\n* b\n<!-- c -->"));
        $this->assertSame("<ol>\n<li>a\n<div>x</div>\n</li>\n</ol>", $this->commonMark("1. a\n<div>x</div>"));
        $this->assertSame("<ul>\n<li>a</li>\n</ul>\n<!-- c -->", $this->commonMark("* a\n\n<!-- c -->"));
    }

    /**
     * Known differences, pinned. Parsedown's output is broken or the input is
     * an edge no site uses.
     */
    #[Test]
    public function known_differences_from_parsedown()
    {
        // Parsedown let strong cross a code span: `<strong> a `c</strong>d` b**`.
        $this->assertSame('<p><strong> a <code>c**d</code> b</strong></p>', $this->commonMark('** a `c**d` b**'));
        // A run Parsedown splits (`*` + `<em> x</em>`) stays text.
        $this->assertSame('<p>** x*</p>', $this->commonMark('** x*'));
        // Triple runs nest the other way round (Parsedown: <strong><em>).
        $this->assertSame('<p><em><strong>x</strong></em></p>', $this->commonMark('***x***'));
        // Parsedown double-escaped entities and kept backslashes in URLs.
        $this->assertSame('<p><a href="/a?x=1&amp;y=2">a</a></p>', $this->commonMark('[a](/a?x=1&amp;y=2)'));
        $this->assertSame('<p><a href="/a_b">a</a></p>', $this->commonMark('[a](/a\_b)'));
        // Reference definitions are still percent-encoded (Parsedown: `/ref&quot;`).
        $this->assertSame('<p><a href="/ref%22">x</a></p>', $this->commonMark("[x]\n\n[x]: /ref\""));
        // An unclosed fence: Parsedown started the code with a newline.
        $this->assertSame('<pre><code>a</code></pre>', $this->commonMark("```\na"));
    }
}
