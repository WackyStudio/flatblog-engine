<?php

use duncan3dc\Laravel\BladeInstance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;

/**
 * The Blade subset docs/templates.md promises, directive by directive.
 */
class BladeSubsetTest extends PHPUnit\Framework\TestCase
{
    private $views;
    private $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->views = sys_get_temp_dir() . '/flatblog-blade-subset-' . bin2hex(random_bytes(4));
        $this->cache = $this->views . '/cache';
        mkdir($this->views);
        file_put_contents($this->views . '/partial.blade.php', 'P{{ $v }}');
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

    private function render(string $template, array $data = []): string
    {
        file_put_contents($this->views . '/test.blade.php', $template);
        $blade = new BladeInstance($this->views, $this->cache, new LegacyBladeDirectives());

        return trim($blade->render('test', $data));
    }

    public static function supported(): array
    {
        return [
            'if' => ["@if(false)\nA\n@elseif(true)\nB\n@else\nC\n@endif", 'B'],
            'unless' => ["@unless(false)\nU\n@endunless", 'U'],
            'foreach' => ["@foreach([1, 2] as \$n)\n{{ \$n }}\n@endforeach", "1\n2"],
            'forelse' => ["@forelse([] as \$n)\nX\n@empty\nNONE\n@endforelse", 'NONE'],
            'for' => ["@for(\$i = 0; \$i < 2; \$i++)\n{{ \$i }}\n@endfor", "0\n1"],
            'continue' => ["@foreach([1, 2] as \$n)\n@continue(\$n == 1)\n{{ \$n }}\n@endforeach", '2'],
            'php block' => ["@php\n\$z = 5;\n@endphp\n{{ \$z }}", '5'],
            'php expression' => ["@php(\$q = 3)\n{{ \$q }}", '3'],
            'include with data' => ["@include('partial', ['v' => 'V'])", 'PV'],
            'each' => ["@each('partial', ['V'], 'v')", 'PV'],
            'push and stack' => ["@push('s')\nS\n@endpush\n@stack('s')", 'S'],
            'yield default' => ["@yield('missing', 'DEFAULT')", 'DEFAULT'],
            'verbatim' => ["@verbatim\n{{ x }}\n@endverbatim", '{{ x }}'],
            'escaped echo' => ["{{ '<b>é' }}", '&lt;b&gt;&eacute;'],
            'no double encoding' => ["{{ '&amp;' }}", '&amp;'],
            'raw echo' => ["{!! '<b>' !!}", '<b>'],
            'triple braces escape' => ["{{{ '<i>' }}}", '&lt;i&gt;'],
            'escaped at' => ['@@if', '@if'],
            'while' => ["@while(false)\nW\n@endwhile\nok", 'ok'],
            'includeIf' => ["@includeIf('missing')\nok", 'ok'],
            'section and show' => ["@section('a')\nS\n@show", 'S'],
            'hasSection' => ["@section('a')\nS\n@endsection\n@hasSection('a')\nH\n@endif", 'H'],
            'unset' => ["@php(\$u = 1)\n@unset(\$u)\n{{ isset(\$u) ? 'set' : 'unset' }}", 'unset'],
            'plain php' => ["<?php echo strtoupper('x'); ?>", 'X'],
        ];
    }

    #[Test]
    #[DataProvider('supported')]
    public function blade_5_2_constructs_work(string $template, string $expected)
    {
        $this->assertSame($expected, $this->render($template));
    }

    public static function plainText(): array
    {
        return [
            'isset' => ['@isset($a) A @endisset'],
            'json' => ["@json(['a' => 1])"],
            'class' => ["@class(['a'])"],
            'auth' => ['@auth A @endauth'],
            'once' => ['@once O @endonce'],
            'csrf' => ['@csrf'],
            'selected' => ['@selected(true)'],
            'env' => ["@env('local') E @endenv"],
            'json-ld' => ['"@context": "https://schema.org", "@type": "Thing"'],
            'component tag' => ['<x-alert>Hi</x-alert>'],
            'switch' => ['@switch($a) @case(1) A @endswitch'],
        ];
    }

    #[Test]
    #[DataProvider('plainText')]
    public function newer_directives_and_component_tags_stay_text(string $template)
    {
        $this->assertSame($template, $this->render($template));
    }

    #[Test]
    public function the_5_2_echo_default_with_or_is_not_supported()
    {
        // 5.2 printed 'D'. Now `or` is PHP's: the result is a boolean, printed as 1.
        set_error_handler(function () {
            return true;
        }, E_WARNING);

        try {
            $this->assertSame('1', $this->render("{{ \$missing or 'D' }}"));
        } finally {
            restore_error_handler();
        }

        $this->assertSame('D', $this->render("{{ \$missing ?? 'D' }}"));
    }

    #[Test]
    public function extends_and_yield_build_layouts()
    {
        file_put_contents($this->views . '/layout.blade.php', "<main>@yield('content')</main>");

        $this->assertSame("<main>Body\n</main>", $this->render("@extends('layout')\n@section('content')\nBody\n@endsection"));
    }

    #[Test]
    public function a_directive_right_after_a_letter_or_digit_is_text()
    {
        $this->assertSame('x@if(true) y', $this->render('x@if(true) y'));
    }

    #[Test]
    public function empty_outside_forelse_breaks_the_view()
    {
        $this->expectExceptionMessage('syntax error, unexpected end of file');

        $this->render("@empty([])\nE\n@endempty");
    }

    #[Test]
    public function directives_that_need_laravel_fail()
    {
        $this->expectException(\Throwable::class);
        $this->expectExceptionMessage('app()');

        $this->render("@lang('x')");
    }
}
