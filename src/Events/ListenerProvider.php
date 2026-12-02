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
     * @var array[] Each with type, listener, priority and order.
     */
    private $listeners = [];

    public function listen(string $eventType, callable $listener, int $priority = 0)
    {
        $this->listeners[] = [
            'type' => $eventType,
            'listener' => $listener,
            'priority' => $priority,
            'order' => count($this->listeners),
        ];
    }

    public function subscribe(Subscriber $subscriber)
    {
        $subscriber->subscribe($this);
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
