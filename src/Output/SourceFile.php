<?php
namespace WackyStudio\Flatblog\Output;

/**
 * A build file whose contents are an existing site file, copied as is.
 *
 * Only the path is kept, so images and media are never loaded into memory.
 */
class SourceFile
{
    /**
     * @var string Path in the site filesystem.
     */
    private $path;

    public function __construct(string $path)
    {
        $this->path = $path;
    }

    public function path(): string
    {
        return $this->path;
    }
}
