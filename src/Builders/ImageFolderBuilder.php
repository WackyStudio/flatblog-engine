<?php
namespace WackyStudio\Flatblog\Builders;

use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Events\ImageProcessed;
use WackyStudio\Flatblog\Output\SourceFile;
use WackyStudio\Flatblog\Site\Site;

class ImageFolderBuilder implements BuilderContract
{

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

    public function __construct(?EventDispatcherInterface $events = null)
    {
        $this->events = $events;
    }

    /**
     * Images from every entity's images/ folder, flattened into build/images/.
     * When two images share a basename, the first in listing order wins.
     *
     * @return array<string, SourceFile> Path in build/ => source file
     */
    public function build(Site $site)
    {
        $images = [];

        collect($site->images())->filter(function($file){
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
