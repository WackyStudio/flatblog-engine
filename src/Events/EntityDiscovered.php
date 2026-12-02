<?php
namespace WackyStudio\Flatblog\Events;

/**
 * A post or page was read from its settings.yml (and the content it references).
 */
final class EntityDiscovered implements BuildEvent
{
    const POST = 'post';
    const PAGE = 'page';

    /**
     * @param string $type   post or page
     * @param string $source The entity's folder, relative to the site root.
     * @param string $url    Where it is published, e.g. `/blog/frontend/sass/`.
     */
    public function __construct(
        public readonly string $type,
        public readonly string $source,
        public readonly string $url
    ) {
    }

    public function name(): string
    {
        return 'EntityDiscovered';
    }

    public function payload(): array
    {
        return ['type' => $this->type, 'source' => $this->source, 'url' => $this->url];
    }
}
