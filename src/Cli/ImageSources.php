<?php
namespace WackyStudio\Flatblog\Cli;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;

/**
 * Reads the images `flatblog add:images` copies into a site. They usually
 * live outside it (a download folder), so this Filesystem is rooted at `/` and
 * is only ever read from. Only real images are accepted, so no other file
 * (a key, a .env) can be copied into a site and published by mistake.
 */
class ImageSources
{
    public function __construct(private Filesystem $files, private string $cwd)
    {
    }

    /**
     * @param string $path Absolute, or relative to the folder flatblog runs in.
     *
     * @return array `name` (the file name) and `contents`.
     *
     * @throws CliError
     */
    public function read(string $path): array
    {
        $path = str_replace('\\', '/', $path);
        $absolute = str_starts_with($path, '/') ? $path : rtrim($this->cwd, '/') . '/' . $path;
        $name = basename($absolute);

        try {
            if (!$this->files->fileExists(ltrim($absolute, '/'))) {
                throw new CliError('missing-file', "{$path} does not exist or is not a file.");
            }
            $contents = $this->files->read(ltrim($absolute, '/'));
        } catch (FilesystemException $e) {
            throw new CliError('missing-file', "{$path} can't be read: " . $e->getMessage());
        }

        if ($name === '' || $name[0] === '.' || preg_match('/[\x00-\x1f\/\\\\]/', $name)) {
            throw new CliError('invalid-name', "\"{$name}\" is not a usable image file name.", 'Rename the file, e.g. hero.jpg.');
        }

        if (!$this->isImage($contents)) {
            throw new CliError('not-an-image', "{$path} is not an image (JPEG, PNG, GIF, BMP, WebP, AVIF or SVG).", 'Only images can be added.');
        }

        return ['name' => $name, 'contents' => $contents];
    }

    private function isImage(string $contents): bool
    {
        if (@getimagesizefromstring($contents) !== false) {
            return true;
        }

        $head = substr($contents, 0, 4096);

        return (bool) preg_match('/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/is', $head);
    }
}
