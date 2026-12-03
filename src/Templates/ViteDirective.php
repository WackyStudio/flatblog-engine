<?php
namespace WackyStudio\Flatblog\Templates;

use duncan3dc\Laravel\Directives;
use duncan3dc\Laravel\DirectivesInterface;
use Illuminate\View\Compilers\BladeCompiler;

/**
 * The `@vite(...)` directive: `@vite('resources/js/app.js')`,
 * `@vite(['resources/css/style.css', 'resources/js/app.js'])`.
 *
 * It compiles to a call to the Vite\ViteTags shared with the views as
 * SHARED, so the tags are worked out when a page renders: compiled views are
 * cached in temp/, and the hot file and manifest change without the template
 * changing. Problems become warnings raised from the compiled view, so build
 * diagnostics report them as site issues in the template that used `@vite`.
 *
 * Only `@vite` immediately followed by `(` is the directive. Anything else,
 * such as the scaffold's literal `http://localhost:5173/@vite/client`, `@vite (`
 * or `@@vite(`, is left alone and stays plain text through
 * LegacyBladeDirectives, exactly as before. This runs as a Blade extension
 * registered before LegacyBladeDirectives' own, so its Blade 5.2 allow-list is
 * unchanged.
 */
class ViteDirective implements DirectivesInterface
{
    /**
     * The name the ViteTags instance is shared with the views under.
     */
    const SHARED = '__flatblogVite';

    /**
     * `@vite(` and balanced parentheses (quoted strings may hold any of them),
     * plus a newline right after it, which PHP's `?>` would swallow.
     */
    const PATTERN = <<<'REGEX'
/(?<![\w@])@vite(\((?:[^()'"]++|'(?:[^'\\]|\\.)*+'|"(?:[^"\\]|\\.)*+"|(?1))*\))(\r?\n)?/
REGEX;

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

        $blade->extend(function ($value) {
            return $this->compile($value);
        });
    }

    public function compile(string $value): string
    {
        return preg_replace_callback(self::PATTERN, function ($match) use ($value) {
            $expression = trim(substr($match[1][0], 1, -1));
            $arguments = $expression === '' ? '' : ', ' . $expression;
            $newline = isset($match[2]) && $match[2][1] >= 0 ? $match[2][0] : '';

            $call = "\$__env->shared('" . self::SHARED . "')->tags(function (\$message) { trigger_error(\$message, E_USER_WARNING); }{$arguments})";

            // Several tags go on lines of their own, indented like the directive.
            $indent = $this->indentation($value, $match[0][1]);
            if ($indent !== '') {
                $call = 'str_replace("\\n", ' . var_export("\n" . $indent, true) . ', ' . $call . ')';
            }

            return "<?php echo {$call}; ?>" . $newline . $newline;
        }, $value, -1, $count, PREG_OFFSET_CAPTURE);
    }

    /**
     * The spaces and tabs before $offset when nothing else precedes it on its line.
     */
    private function indentation(string $value, int $offset): string
    {
        $start = strrpos(substr($value, 0, $offset), "\n");
        $before = substr($value, $start === false ? 0 : $start + 1, $offset - ($start === false ? 0 : $start + 1));

        return preg_match('/^[ \t]*$/', $before) ? $before : '';
    }
}
