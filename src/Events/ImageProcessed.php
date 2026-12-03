<?php
namespace WackyStudio\Flatblog\Events;

/**
 * An image was staged for build/: an original, copied as it is, or (with
 * `images:` widths or formats in config.yml) one of its variants.
 */
final class ImageProcessed implements BuildEvent
{
    /**
     * @param string      $source Relative to the site root.
     * @param string      $path   Relative to build/.
     * @param int|null    $width  A variant's width; null for an original.
     * @param string|null $format A variant's format; null for an original.
     * @param bool|null   $cached Whether a variant came from the cache; null for an original.
     */
    public function __construct(
        public readonly string $source,
        public readonly string $path,
        public readonly ?int $width = null,
        public readonly ?string $format = null,
        public readonly ?bool $cached = null
    ) {
    }

    public function name(): string
    {
        return 'ImageProcessed';
    }

    public function payload(): array
    {
        $payload = ['source' => $this->source, 'path' => $this->path];

        if ($this->width !== null) {
            $payload['variant'] = ['width' => $this->width, 'format' => $this->format, 'cached' => $this->cached];
        }

        return $payload;
    }
}
