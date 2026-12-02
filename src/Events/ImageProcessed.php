<?php
namespace WackyStudio\Flatblog\Events;

/**
 * An image was staged for build/. Today images are copied as they are.
 */
final class ImageProcessed implements BuildEvent
{
    /**
     * @param string $source Relative to the site root.
     * @param string $path   Relative to build/.
     */
    public function __construct(
        public readonly string $source,
        public readonly string $path
    ) {
    }

    public function name(): string
    {
        return 'ImageProcessed';
    }

    public function payload(): array
    {
        return ['source' => $this->source, 'path' => $this->path];
    }
}
