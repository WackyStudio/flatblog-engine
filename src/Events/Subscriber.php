<?php
namespace WackyStudio\Flatblog\Events;

/**
 * A listener that registers its own handlers, with their priorities.
 */
interface Subscriber
{
    public function subscribe(ListenerProvider $listeners);
}
