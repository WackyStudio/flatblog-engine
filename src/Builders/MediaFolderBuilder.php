<?php

namespace WackyStudio\Flatblog\Builders;

use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Filesystem\Listing;
use WackyStudio\Flatblog\Output\SourceFile;

class MediaFolderBuilder implements BuilderContract
{

    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Every file under media/, subfolders included, copied to the same place under build/media/.
     *
     * @return array<string, SourceFile> Path in build/ => source file
     */
    public function build()
    {
        return collect(Listing::contents($this->filesystem, 'media', true))
            ->filter(function ($item) {
                return $item['type'] === 'file';
            })
            ->flatMap(function ($item) {
                return [$item['path'] => new SourceFile($item['path'])];
            })
            ->toArray();
    }
}
