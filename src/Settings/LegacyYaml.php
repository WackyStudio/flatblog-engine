<?php
namespace WackyStudio\Flatblog\Settings;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * YAML parsing with symfony/yaml 3.2's handling of duplicate keys.
 *
 * symfony/yaml 3.2 accepted a key that appears twice in one mapping: the
 * later value replaced the earlier one only when the earlier one was null.
 * symfony/yaml 4 and later throw instead, and many existing settings.yml
 * files repeat keys. Each repeated key is renamed to a placeholder, the YAML
 * is parsed, and the placeholders are then folded back with the 3.2 rule.
 */
class LegacyYaml
{
    const PLACEHOLDER = "\x00flatblog-duplicate-key-";

    public static function parse(string $yaml)
    {
        $lines = null;
        $duplicates = [];

        while (true) {
            try {
                $parsed = Yaml::parse($yaml);
                break;
            } catch (ParseException $e) {
                $lines = $lines ?? explode("\n", $yaml);
                $renamed = self::renameDuplicateKey($e, $lines, count($duplicates));

                if ($renamed === null) {
                    throw $e;
                }

                $duplicates[] = $renamed;
                $yaml = implode("\n", $lines);
            }
        }

        return $duplicates === [] ? $parsed : self::fold($parsed, $duplicates);
    }

    /**
     * @return string|null The duplicated key, or null if $e is not a duplicate key error we can handle.
     */
    private static function renameDuplicateKey(ParseException $e, array &$lines, int $index)
    {
        if (!preg_match('/^Duplicate key "(.*)" detected at line \d+ \(near "/s', $e->getMessage(), $match)) {
            return null;
        }

        $key = $match[1];
        $lineIndex = $e->getParsedLine() - 1;

        if (!isset($lines[$lineIndex])) {
            return null;
        }

        $line = $lines[$lineIndex];
        $indent = strlen($line) - strlen(ltrim($line, ' '));
        $rest = substr($line, $indent);

        foreach ([$key, "'" . str_replace("'", "''", $key) . "'", '"' . addcslashes($key, '"\\') . '"'] as $written) {
            if (strncmp($rest, $written . ':', strlen($written) + 1) === 0) {
                // A double-quoted YAML key; "\0" is the NUL that starts PLACEHOLDER.
                $placeholder = '"\0flatblog-duplicate-key-' . $index . '"';
                $lines[$lineIndex] = substr($line, 0, $indent) . $placeholder . substr($rest, strlen($written));

                return (string) $key;
            }
        }

        return null;
    }

    private static function fold($value, array $duplicates)
    {
        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::fold($item, $duplicates);
        }

        foreach ($value as $key => $item) {
            if (!is_string($key) || strpos($key, self::PLACEHOLDER) !== 0) {
                continue;
            }

            $original = $duplicates[(int) substr($key, strlen(self::PLACEHOLDER))];
            unset($value[$key]);

            if (!isset($value[$original])) {
                $value[$original] = $item;
            }
        }

        return $value;
    }
}
