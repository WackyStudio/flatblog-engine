<?php
namespace WackyStudio\Flatblog\Events;

/**
 * build/ already had exactly this content, so the file was not touched (its mtime is kept).
 * Only sent when build/ is actually published, never for --dry-run or a failed build.
 */
final class FileUnchanged implements BuildEvent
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
        return 'FileUnchanged';
    }

    public function payload(): array
    {
        return ['path' => $this->path];
    }
}
