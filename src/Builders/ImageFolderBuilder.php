<?php
namespace WackyStudio\Flatblog\Builders;

use League\Flysystem\Filesystem;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Entities\RawEntity;
use WackyStudio\Flatblog\Events\ImageProcessed;
use WackyStudio\Flatblog\Filesystem\Listing;
use WackyStudio\Flatblog\Output\SourceFile;

class ImageFolderBuilder implements BuilderContract
{

    /**
     * @var array
     */
    private $rawEntities;
    /**
     * @var Filesystem
     */
    private $fileSystem;

    private $imagesFileTypes = [
        'jpg',
        'png',
        'gif',
        'bmp',
        'svg',
        'webp',
    ];

    /**
     * @var EventDispatcherInterface|null
     */
    private $events;

    public function __construct(array $rawEntities, Filesystem $fileSystem, ?EventDispatcherInterface $events = null)
    {
        $this->events = $events;
        $this->rawEntities = $rawEntities;
        $this->fileSystem = $fileSystem;
    }

    /**
     * Images from every entity's images/ folder, flattened into build/images/.
     * When two images share a basename, the first in listing order wins.
     *
     * @return array<string, SourceFile> Path in build/ => source file
     */
    public function build()
    {
        $images = [];

        collect($this->rawEntities)->flatMap(function (RawEntity $rawEntity) {
            return collect(Listing::contents($this->fileSystem, $rawEntity->getPath().'/images'));
        })->filter(function($file){
            return $file['type'] !== 'dir';
        })->filter(function($file){
            return collect($this->imagesFileTypes)->contains($file['extension']);
        })->each(function ($image) use (&$images) {

            $destination = "images/{$image['basename']}";

            if(!isset($images[$destination]))
            {
                $images[$destination] = new SourceFile($image['path']);

                if ($this->events !== null) {
                    $this->events->dispatch(new ImageProcessed($image['path'], $destination));
                }
            }
        });

        return $images;
    }
}
