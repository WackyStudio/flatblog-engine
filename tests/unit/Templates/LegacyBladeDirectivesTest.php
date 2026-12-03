<?php

use duncan3dc\Laravel\BladeInstance;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;

class LegacyBladeDirectivesTest extends PHPUnit\Framework\TestCase
{
    private $views;
    private $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->views = sys_get_temp_dir() . '/flatblog-legacy-blade-' . bin2hex(random_bytes(4));
        $this->cache = $this->views . '/cache';
        mkdir($this->views);
    }

    protected function tearDown(): void
    {
        foreach (array_merge(glob($this->cache . '/*') ?: [], glob($this->views . '/*.php') ?: []) as $file) {
            unlink($file);
        }
        @rmdir($this->cache);
        rmdir($this->views);

        parent::tearDown();
    }

    private function render($template, array $data = [])
    {
        file_put_contents($this->views . '/test.blade.php', $template);
        $blade = new BladeInstance($this->views, $this->cache, new LegacyBladeDirectives());

        return $blade->render('test', $data);
    }

    #[Test]
    public function echoes_escape_with_htmlentities_and_do_not_double_encode()
    {
        $this->assertSame('F&oslash;rste &amp; &lt;b&gt; &amp;', $this->render('{{ $value }}', ['value' => 'Første & <b> &amp;']));
        $this->assertSame('', $this->render('{{ $value }}', ['value' => null]));
    }

    #[Test]
    public function directives_added_after_blade_5_2_stay_plain_text()
    {
        $template = '{"@context": "https://schema.org", "@type": "Thing", "@id": "x"} @session(\'a\') @class([\'b\']) @@if';

        $this->assertSame('{"@context": "https://schema.org", "@type": "Thing", "@id": "x"} @session(\'a\') @class([\'b\']) @if', $this->render($template));
    }

    #[Test]
    public function blade_5_2_directives_still_compile()
    {
        $this->assertSame("yes\n", $this->render("@if(\$on)\nyes\n@else\nno\n@endif\n", ['on' => true]));
    }

    #[Test]
    public function comments_swallow_the_following_newline()
    {
        $this->assertSame("a\nb\n", $this->render("a\n{{-- comment --}}\nb\n"));
    }

    #[Test]
    public function component_tags_stay_plain_text()
    {
        $this->assertSame('<x-alert type="error"/>', $this->render('<x-alert type="error"/>'));
    }

    #[Test]
    public function echo_defaults_compile_as_in_blade_5_2()
    {
        $this->assertSame('isset($x) ? $x : \'d\'', LegacyBladeDirectives::echoDefault('$x or \'d\''));
        $this->assertSame('isset($post->title) ? $post->title : $site or \'x\'', LegacyBladeDirectives::echoDefault('$post->title or $site or \'x\''));
        // Only an expression that starts with a variable.
        $this->assertSame('trim($x) or \'d\'', LegacyBladeDirectives::echoDefault('trim($x) or \'d\''));
        $this->assertSame('$color', LegacyBladeDirectives::echoDefault('$color'));

        $template = "<p>{{ \$name or 'Guest' }}</p>\n{{ \$title or \$fallback }}\n{!! \$html or '<i>none</i>' !!} @{{ \$raw or 'kept' }} {{ \$set or 'no' }}";
        $this->assertSame(
            "<p>Guest</p>\nFB\n<i>none</i> {{ \$raw or 'kept' }} yes",
            $this->render($template, ['fallback' => 'FB', 'set' => 'yes'])
        );
    }
}
