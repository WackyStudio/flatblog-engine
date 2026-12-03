<?php
namespace WackyStudio\Flatblog\Templates;

use duncan3dc\Laravel\Directives;
use duncan3dc\Laravel\DirectivesInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\View\Compilers\BladeCompiler;

/**
 * Makes the current Blade compiler render site templates the way
 * illuminate/view 5.2 (duncan3dc/blade 3.3) did.
 *
 * - `{{ }}` escapes with 5.2's e(): htmlentities() without double encoding.
 *   Current Blade uses htmlspecialchars() with double encoding.
 * - Directives Blade has learned since 5.2 stay plain text. JSON-LD like
 *   `"@context": "https://schema.org"` would otherwise compile as Blade 12's
 *   `@context` directive.
 * - `{{-- --}}` comments compile to a PHP block comment as in 5.2. Its
 *   closing PHP tag swallows the newline after the comment. Current Blade
 *   deletes comments and keeps the newline.
 * - `<x-…>` component tags stay plain text.
 * - Echo defaults work as in 5.2: `{{ $x or 'default' }}` prints the default
 *   when `$x` is not set. Current Blade reads `or` as PHP's and prints `1`.
 */
class LegacyBladeDirectives implements DirectivesInterface
{
    /**
     * The compile*() methods of illuminate/view 5.2's BladeCompiler.
     */
    const BLADE_52_DIRECTIVES = [
        'append', 'break', 'can', 'cannot', 'choice', 'comments', 'continue', 'each', 'echodefaults', 'echos',
        'else', 'elsecan', 'elsecannot', 'elseif', 'empty', 'endcan', 'endcannot', 'endfor', 'endforeach',
        'endforelse', 'endif', 'endphp', 'endpush', 'endsection', 'endunless', 'endwhile', 'escapedechos',
        'extends', 'extensions', 'for', 'foreach', 'forelse', 'hassection', 'if', 'include', 'includeif',
        'inject', 'lang', 'overwrite', 'php', 'push', 'rawechos', 'regularechos', 'section', 'show', 'stack',
        'statements', 'stop', 'string', 'unless', 'unset', 'while', 'yield',
    ];

    /**
     * @var DirectivesInterface
     */
    private $directives;

    public function __construct(?DirectivesInterface $directives = null)
    {
        $this->directives = $directives ?? new Directives();
    }

    public function register(BladeCompiler $blade): void
    {
        $this->directives->register($blade);

        $blade->withoutComponentTags();
        $blade->prepareStringsForCompilationUsing(function ($value) {
            return preg_replace('/\{\{--(.*?)--\}\}/s', '<?php /*$1*/ ?>', $value);
        });
        $blade->setEchoFormat('\\' . self::class . '::e(%s)');

        $blade->extend(function ($value) use ($blade) {
            return $this->escapeNewDirectives($value, $blade);
        });
        $blade->extend(function ($value) {
            return $this->restoreEchoDefaults($value);
        });
    }

    /**
     * illuminate/support 5.2's e().
     */
    public static function e($value)
    {
        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        return htmlentities($value ?? '', ENT_QUOTES, 'UTF-8', false);
    }

    /**
     * illuminate/view 5.2's compileEchoDefaults(): `$x or 'd'` becomes
     * `isset($x) ? $x : 'd'`, when the expression starts with a variable.
     */
    public static function echoDefault($expression)
    {
        return preg_replace('/^(?=\$)(.+?)(?:\s+or\s+)(.+?)$/s', 'isset($1) ? $1 : $2', $expression);
    }

    /**
     * Rewrite echoes with a 5.2 default before Blade compiles them. The tags,
     * patterns and order (raw, escaped, regular) are 5.2's; `@{{ }}` stays as written.
     */
    private function restoreEchoDefaults($value)
    {
        foreach ([['{!!', '!!}'], ['{{{', '}}}'], ['{{', '}}']] as [$open, $close]) {
            $pattern = sprintf('/(@)?%s\s*(.+?)\s*%s(\r?\n)?/s', preg_quote($open, '/'), preg_quote($close, '/'));

            $value = preg_replace_callback($pattern, function ($matches) use ($open, $close) {
                $expression = self::echoDefault($matches[2]);

                if ($matches[1] !== '' || $expression === $matches[2]) {
                    return $matches[0];
                }

                return $open . ' ' . $expression . ' ' . $close . ($matches[3] ?? '');
            }, $value);
        }

        return $value;
    }

    /**
     * Turn `@name` into `@@name`, which Blade prints as `@name`, when 5.2
     * would not have compiled it.
     */
    private function escapeNewDirectives($value, BladeCompiler $blade)
    {
        $custom = $blade->getCustomDirectives();

        return preg_replace_callback('/(?<![\w@])@(\w+)/', function ($match) use ($custom) {
            $name = $match[1];

            if (isset($custom[$name])
                || in_array(strtolower($name), self::BLADE_52_DIRECTIVES, true)
                || !method_exists(BladeCompiler::class, 'compile' . ucfirst($name))) {
                return $match[0];
            }

            return '@' . $match[0];
        }, $value);
    }
}
