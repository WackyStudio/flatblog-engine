<?php
namespace WackyStudio\Flatblog\Events;

final class BuildStarted implements BuildEvent
{
    public function __construct(
        public readonly bool $strict = false,
        public readonly bool $dryRun = false,
        public readonly bool $clean = false
    ) {
    }

    public function name(): string
    {
        return 'BuildStarted';
    }

    public function payload(): array
    {
        return ['strict' => $this->strict, 'dryRun' => $this->dryRun, 'clean' => $this->clean];
    }
}
