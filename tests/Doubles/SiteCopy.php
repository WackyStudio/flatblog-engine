<?php
namespace WackyStudio\Flatblog\Tests\Doubles;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A fresh copy of a test site under tests/temp/, with an empty temp/ for
 * Blade. Tests change copies only: tests/fixtures/site is in the golden corpus.
 */
final class SiteCopy
{
    public static function make(string $name, string $source = __DIR__ . '/../fixtures/site'): string
    {
        $target = __DIR__ . '/../temp/cli/' . $name;
        self::remove($target);
        mkdir($target . '/temp', 0777, true);

        $source = realpath($source);
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($items as $item) {
            $path = $target . substr($item->getPathname(), strlen($source));
            if ($item->isDir()) {
                if (!is_dir($path)) {
                    mkdir($path);
                }
            } else {
                copy($item->getPathname(), $path);
                touch($path, $item->getMTime());
            }
        }

        return realpath($target);
    }

    public static function remove(string $path)
    {
        if (is_link($path)) {
            unlink($path);

            return;
        }
        if (!file_exists($path)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }

    /**
     * @return array<string, string> Site-relative path => sha256 of every file, sorted.
     */
    public static function hashes(string $site, array $skip = ['temp']): array
    {
        $hashes = [];
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site, FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            $relative = substr($item->getPathname(), strlen($site) + 1);
            if (!in_array(explode('/', $relative)[0], $skip, true)) {
                $hashes[$relative] = hash_file('sha256', $item->getPathname());
            }
        }
        ksort($hashes, SORT_STRING);

        return $hashes;
    }
}
