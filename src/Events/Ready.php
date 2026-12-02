<?php
namespace WackyStudio\Flatblog\Events;

/**
 * `watch --stdio` has booted and reads messages from stdin. Sent once, first.
 */
final class Ready implements BuildEvent
{
    public function name(): string
    {
        return 'Ready';
    }

    public function payload(): array
    {
        return [];
    }
}
