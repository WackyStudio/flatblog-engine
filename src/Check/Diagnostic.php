<?php
namespace WackyStudio\Flatblog\Check;

/**
 * One finding of `flatblog check`, as an array in the shape of docs/cli-json.md:
 * severity, code, message, file, line, location, hint, origin, count, pages.
 */
final class Diagnostic
{
    const SEVERITIES = ['error', 'warning', 'notice', 'deprecation'];

    public static function make(string $severity, string $code, string $message, string $file, ?int $line, string $hint, string $origin = 'site', int $count = 1, array $pages = []): array
    {
        return [
            'severity' => $severity,
            'code' => $code,
            'message' => $message,
            'file' => $file,
            'line' => $line,
            'location' => $line === null ? $file : "{$file}:{$line}",
            'hint' => $hint,
            'origin' => $origin,
            'count' => $count,
            'pages' => $pages,
        ];
    }

    /**
     * @return array [file, line or null] from `file:line` or `file`.
     */
    public static function split(string $location): array
    {
        return preg_match('/^(.*):(\d+)$/s', $location, $match) ? [$match[1], (int) $match[2]] : [$location, null];
    }

    /**
     * @return array{errors: int, warnings: int, engine: int} Errors; other site
     *               issues (warnings, notices, deprecations); issues in engine code.
     */
    public static function count(array $diagnostics): array
    {
        $counts = ['errors' => 0, 'warnings' => 0, 'engine' => 0];

        foreach ($diagnostics as $diagnostic) {
            if ($diagnostic['severity'] === 'error') {
                $counts['errors']++;
            } elseif ($diagnostic['origin'] === 'site') {
                $counts['warnings']++;
            } else {
                $counts['engine']++;
            }
        }

        return $counts;
    }

    /**
     * A fix hint for a PHP or engine message raised while rendering.
     */
    public static function hintFor(string $message, bool $site): string
    {
        if (!$site) {
            return 'Raised in engine or vendor code, not by the site; nothing to fix in the site.';
        }

        if (preg_match('/^Undefined variable \$(\w+)/', $message, $match)) {
            return "The template reads \${$match[1]}, which the page's settings.yml doesn't set. Add {$match[1]}: there, or guard it in the template with isset().";
        }

        if (preg_match('/^Undefined (array key|index|offset)/', $message)) {
            return 'The template reads a key that the settings or config.yml do not set. Add it, or guard it with isset().';
        }

        if (preg_match('/on null$/', $message)) {
            return 'The template uses a value that is missing, e.g. a setting that is not set or a related post that does not exist.';
        }

        if (str_starts_with($message, 'image not copied')) {
            return 'Rename one of the two images, or set images.nested: true in config.yml (that changes image URLs).';
        }

        if (stripos($message, 'vite') !== false) {
            return 'Run vite build first, or check that the entry is an input in vite.config.';
        }

        return 'Look at the file and line named; flatblog build -v reports the same issue.';
    }
}
