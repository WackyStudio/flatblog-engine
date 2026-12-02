<?php
namespace WackyStudio\Flatblog\Events;

/**
 * The previous build wrote this file, this build no longer produces it, so it was removed.
 * Only sent when build/ is actually published, never for --dry-run or a failed build.
 */
final class FileDeleted implements BuildEvent
{
    /**
     * @param string $path Relative to build/.
     */
    public function __construct(
        public readonly string $path
    ) {
    }

    public function name(): string
    {
        return 'FileDeleted';
    }

    public function payload(): array
    {
        return ['path' => $this->path];
    }
}
