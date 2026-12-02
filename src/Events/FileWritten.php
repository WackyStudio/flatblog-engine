<?php
namespace WackyStudio\Flatblog\Events;

/**
 * build/ did not have this content: the file was created or overwritten.
 * Only sent when build/ is actually published, never for --dry-run or a failed build.
 */
final class FileWritten implements BuildEvent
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
        return 'FileWritten';
    }

    public function payload(): array
    {
        return ['path' => $this->path];
    }
}
