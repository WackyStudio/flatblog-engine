<?php
namespace WackyStudio\Flatblog\Events;

/**
 * `watch --stdio` saw a change it cannot pick up in a running process
 * (config.yml, vendor/, composer.lock or the engine) and exits with 0 after
 * this event. The driver starts a new process.
 */
final class RestartRequired implements BuildEvent
{
    /**
     * @param string[] $paths The changed paths that require the restart, as received.
     */
    public function __construct(
        public readonly array $paths
    ) {
    }

    public function name(): string
    {
        return 'RestartRequired';
    }

    public function payload(): array
    {
        return ['paths' => $this->paths];
    }
}
