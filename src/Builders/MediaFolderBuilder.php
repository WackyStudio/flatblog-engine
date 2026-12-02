<?php

namespace WackyStudio\Flatblog\Builders;

use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Filesystem\Listing;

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
     * @inheritdoc
     */
    public function build()
    {
        collect(Listing::contents($this->filesystem, 'media'))->each(function ($item){
            $this->filesystem->writeStream("build/media/{$item['basename']}", $this->filesystem->readStream($item['path']));
        });
    }
}