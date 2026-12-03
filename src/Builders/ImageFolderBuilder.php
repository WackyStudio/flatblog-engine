<?php
namespace WackyStudio\Flatblog\Builders;

use League\Flysystem\Filesystem;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Contracts\BuilderContract;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Events\ImageProcessed;
use WackyStudio\Flatblog\Images\ImageCatalog;
use WackyStudio\Flatblog\Output\SourceFile;
use WackyStudio\Flatblog\Site\Site;

class ImageFolderBuilder implements BuilderContract
{

    /**
     * Copied without `images:` in config.yml, matched case-sensitively.
     */
    const EXTENSIONS = [
        'jpg',
        'png',
        'gif',
        'bmp',
        'svg',
        'webp',
    ];

    private $imagesFileTypes = self::EXTENSIONS;

    /**
     * @var EventDispatcherInterface|null
     */
    private $events;
    /**
     * @var BuildDiagnostics|null
     */
    private $diagnostics;
    /**
     * @var Filesystem|null
     */
    private $filesystem;

    public function __construct(?EventDispatcherInterface $events = null, ?BuildDiagnostics $diagnostics = null, ?Filesystem $filesystem = null)
    {
        $this->events = $events;
        $this->diagnostics = $diagnostics;
        $this->filesystem = $filesystem;
    }

    /**
     * Images from every entity's images/ folder.
     *
     * Without `images:` in config.yml, as before Wave 7: flattened into
     * build/images/, case-sensitive extensions, and when two images share a
     * basename the first in listing order wins. With it, see ImageCatalog.
     *
     * @return array<string, SourceFile> Path in build/ => source file
     */
    public function build(Site $site)
    {
        $catalog = $site->imageCatalog();

        if ($catalog !== null) {
            return $this->buildFromCatalog($catalog);
        }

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
            elseif ($this->differ($image['path'], $images[$destination]->path()))
            {
                $this->warnDropped($image['path'], $images[$destination]->path(), $destination);
            }
        });

        return $images;
    }

    /**
     * @return array<string, SourceFile>
     */
    private function buildFromCatalog(ImageCatalog $catalog): array
    {
        $images = [];

        foreach ($catalog->originals() as $destination => $source) {
            $images[$destination] = new SourceFile($source);
            $this->dispatch(new ImageProcessed($source, $destination));

            foreach ($catalog->variants($destination) as $variant) {
                $images[$variant->path] = new SourceFile($variant->cachePath);
                $this->dispatch(new ImageProcessed($source, $variant->path, $variant->width, $variant->format, !$variant->processed));
            }
        }

        foreach ($catalog->dropped() as [$dropped, $winner, $destination]) {
            if ($this->differ($dropped, $winner)) {
                $this->warnDropped($dropped, $winner, $destination);
            }
        }

        $catalog->finish();

        return $images;
    }

    /**
     * Whether two images differ in content. Identical copies of one image in
     * several entities lose nothing when one is dropped.
     */
    private function differ(string $a, string $b): bool
    {
        if ($this->filesystem === null) {
            return true;
        }

        return $this->filesystem->fileSize($a) !== $this->filesystem->fileSize($b)
            || $this->hash($a) !== $this->hash($b);
    }

    private function hash(string $path): string
    {
        $stream = $this->filesystem->readStream($path);

        try {
            $context = hash_init('xxh128');
            hash_update_stream($context, $stream);

            return hash_final($context);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function warnDropped(string $dropped, string $winner, string $destination)
    {
        if ($this->diagnostics !== null) {
            $this->diagnostics->warn("image not copied: build/{$destination} is already {$winner}, which has the same name (images.nested in config.yml keeps both)", $dropped);
        }
    }

    private function dispatch(ImageProcessed $event)
    {
        if ($this->events !== null) {
            $this->events->dispatch($event);
        }
    }
}
