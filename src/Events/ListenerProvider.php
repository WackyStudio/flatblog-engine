<?php
namespace WackyStudio\Flatblog\Events;

use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Listeners registered per event class or interface, called in priority order
 * (highest first), then in the order they were registered.
 *
 * An event matches every listener registered for its class, a parent class or
 * an interface it implements.
 */
class ListenerProvider implements ListenerProviderInterface
{
    /**
     * @var array[] Each with type, listener, priority, order and owner.
     */
    private $listeners = [];
    /**
     * @var int Registration counter; never reused, so order survives removals.
     */
    private $registered = 0;
    /**
     * @var Subscriber|null The subscriber being subscribed, see subscribe().
     */
    private $owner;

    public function listen(string $eventType, callable $listener, int $priority = 0)
    {
        $this->listeners[] = [
            'type' => $eventType,
            'listener' => $listener,
            'priority' => $priority,
            'order' => $this->registered++,
            'owner' => $this->owner,
        ];
    }

    /**
     * Let $subscriber register its listeners. They are remembered as its own,
     * so unsubscribe() can take them all back.
     */
    public function subscribe(Subscriber $subscriber)
    {
        $previous = $this->owner;
        $this->owner = $subscriber;

        try {
            $subscriber->subscribe($this);
        } finally {
            $this->owner = $previous;
        }
    }

    /**
     * Remove every listener $subscriber registered through subscribe().
     */
    public function unsubscribe(Subscriber $subscriber)
    {
        $this->listeners = array_values(array_filter($this->listeners, function ($entry) use ($subscriber) {
            return $entry['owner'] !== $subscriber;
        }));
    }

    /**
     * @return int How many listeners are registered.
     */
    public function count(): int
    {
        return count($this->listeners);
    }

    /**
     * @return callable[]
     */
    public function getListenersForEvent(object $event): iterable
    {
        $matching = array_filter($this->listeners, function ($entry) use ($event) {
            return $event instanceof $entry['type'];
        });

        usort($matching, function ($a, $b) {
            return [$b['priority'], $a['order']] <=> [$a['priority'], $b['order']];
        });

        return array_column($matching, 'listener');
    }
}
