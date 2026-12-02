<?php
namespace WackyStudio\Flatblog\Events;

/**
 * An event of the build protocol (docs/protocol.md). Events are immutable.
 */
interface BuildEvent
{
    /**
     * The `event` value in the --json stream.
     */
    public function name(): string;

    /**
     * The fields of the --json line besides `v` and `event`. Paths are
     * relative (to the site root, or to build/ for output) with forward slashes.
     */
    public function payload(): array;
}
