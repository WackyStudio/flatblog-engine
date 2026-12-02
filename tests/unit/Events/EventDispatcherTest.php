<?php

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\StoppableEventInterface;
use WackyStudio\Flatblog\Events\BuildEvent;
use WackyStudio\Flatblog\Events\BuildStarted;
use WackyStudio\Flatblog\Events\EventDispatcher;
use WackyStudio\Flatblog\Events\FileWritten;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Events\Subscriber;

class EventDispatcherTest extends PHPUnit\Framework\TestCase
{
    #[Test]
    public function it_calls_matching_listeners_by_priority_then_registration_order_and_returns_the_event()
    {
        $provider = new ListenerProvider();
        $calls = [];
        $provider->listen(BuildStarted::class, function () use (&$calls) { $calls[] = 'first'; });
        $provider->listen(BuildStarted::class, function () use (&$calls) { $calls[] = 'early'; }, 10);
        $provider->listen(BuildStarted::class, function () use (&$calls) { $calls[] = 'second'; });
        $provider->listen(BuildStarted::class, function () use (&$calls) { $calls[] = 'late'; }, -10);
        $provider->listen(FileWritten::class, function () use (&$calls) { $calls[] = 'other event'; });

        $event = new BuildStarted();
        $returned = (new EventDispatcher($provider))->dispatch($event);

        $this->assertSame($event, $returned);
        $this->assertSame(['early', 'first', 'second', 'late'], $calls);
    }

    #[Test]
    public function listeners_for_an_interface_receive_every_implementing_event()
    {
        $provider = new ListenerProvider();
        $names = [];
        $provider->listen(BuildEvent::class, function (BuildEvent $event) use (&$names) { $names[] = $event->name(); });

        $dispatcher = new EventDispatcher($provider);
        $dispatcher->dispatch(new BuildStarted());
        $dispatcher->dispatch(new FileWritten('index.html'));
        $dispatcher->dispatch(new stdClass());

        $this->assertSame(['BuildStarted', 'FileWritten'], $names);
    }

    #[Test]
    public function a_stopped_event_reaches_no_further_listeners()
    {
        $event = new class implements StoppableEventInterface {
            public $calls = 0;
            public function isPropagationStopped(): bool
            {
                return $this->calls >= 1;
            }
        };

        $provider = new ListenerProvider();
        $provider->listen(get_class($event), function ($e) { $e->calls++; });
        $provider->listen(get_class($event), function ($e) { $e->calls++; });

        (new EventDispatcher($provider))->dispatch($event);

        $this->assertSame(1, $event->calls);
    }

    #[Test]
    public function subscribers_register_their_own_listeners()
    {
        $subscriber = new class implements Subscriber {
            public $seen = 0;
            public function subscribe(ListenerProvider $listeners)
            {
                $listeners->listen(BuildStarted::class, function () { $this->seen++; });
            }
        };

        $provider = new ListenerProvider();
        $provider->subscribe($subscriber);
        (new EventDispatcher($provider))->dispatch(new BuildStarted());

        $this->assertSame(1, $subscriber->seen);
    }
}
