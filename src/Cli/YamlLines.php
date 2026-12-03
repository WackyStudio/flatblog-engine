<?php
namespace WackyStudio\Flatblog\Cli;

use Symfony\Component\Yaml\Yaml;

/**
 * Line-level work on config.yml and settings.yml text: finding where a key is,
 * and changing one top-level `key: value` line.
 *
 * Settings files are never parsed and dumped again, because that would drop
 * comments and the `@import(...)` lines, which are not YAML.
 */
final class YamlLines
{
    /**
     * The line of a key, following nested keys by indentation: ['posts', 'templates', 'single'].
     *
     * @return int|null 1-based.
     */
    public static function lineOf(string $contents, array $keys): ?int
    {
        $lines = preg_split('/\R/', $contents);
        $from = 0;
        $indent = -1;
        $found = null;

        foreach ($keys as $key) {
            $found = null;

            for ($i = $from; $i < count($lines); $i++) {
                if (!preg_match('/^( *)([\'"]?)(.+?)\2\s*:(\s|$)/', $lines[$i], $match)) {
                    continue;
                }

                $depth = strlen($match[1]);

                if ($found === null && $i > $from && $depth <= $indent) {
                    break;
                }

                if ($depth > $indent && $match[3] === (string) $key) {
                    $found = $i;
                    $indent = $depth;
                    $from = $i + 1;
                    break;
                }
            }

            if ($found === null) {
                return null;
            }
        }

        return $found === null ? null : $found + 1;
    }

    /**
     * @return int|null 1-based line of the first line that contains $needle.
     */
    public static function lineContaining(string $contents, string $needle): ?int
    {
        foreach (preg_split('/\R/', $contents) as $number => $line) {
            if (str_contains($line, $needle)) {
                return $number + 1;
            }
        }

        return null;
    }

    /**
     * The value of a top-level `key: value` line as written, or null without one.
     */
    public static function topLevelValue(string $contents, string $key): ?string
    {
        foreach (preg_split('/\R/', $contents) as $line) {
            if (preg_match(self::topLevelPattern($key), $line, $match)) {
                return trim($match[2] ?? '');
            }
        }

        return null;
    }

    /**
     * Set a top-level key to a scalar. Replaces its line when the key is there
     * with a value on that same line, appends `key: value` when it isn't.
     *
     * @throws CliError when the key holds a nested value or appears twice.
     */
    public static function setTopLevel(string $contents, string $key, $value): string
    {
        $lines = preg_split('/\R/', $contents);
        $eol = str_contains($contents, "\r\n") ? "\r\n" : "\n";
        $at = [];

        foreach ($lines as $number => $line) {
            if (preg_match(self::topLevelPattern($key), $line)) {
                $at[] = $number;
            }
        }

        $new = $key . ': ' . Yaml::dump($value);

        if (count($at) > 1) {
            throw new CliError('settings-edit', "\"{$key}\" appears more than once in this settings.yml.", 'Remove the duplicate by hand first.');
        }

        if ($at === []) {
            $trimmed = rtrim($contents, "\r\n");

            return ($trimmed === '' ? '' : $trimmed . $eol) . $new . $eol;
        }

        preg_match(self::topLevelPattern($key), $lines[$at[0]], $match);
        $current = trim($match[2] ?? '');
        $next = $lines[$at[0] + 1] ?? '';

        if (($current !== '' && in_array($current[0], ['|', '>', '&', '*', '[', '{', '#'], true)) || preg_match('/^\s+\S/', $next)) {
            throw new CliError('settings-edit', "\"{$key}\" holds a nested or multi-line value, which can't be replaced safely.", "Edit {$key} by hand.");
        }

        $lines[$at[0]] = $new;

        return implode($eol, $lines);
    }

    private static function topLevelPattern(string $key): string
    {
        return '/^([\'"]?)' . preg_quote($key, '/') . '\1[ \t]*:(?:[ \t]+(.*))?$/';
    }
}
