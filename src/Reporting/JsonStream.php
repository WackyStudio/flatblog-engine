<?php
namespace WackyStudio\Flatblog\Reporting;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Events\BuildEvent;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Events\Subscriber;

/**
 * `--json`: every build event as one line of JSON (NDJSON), see docs/protocol.md.
 *
 * Lines are written raw (no console formatting) and also under -q, so the
 * stream is the same at every verbosity.
 */
class JsonStream implements Subscriber
{
    const VERSION = 1;

    const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    /**
     * @var OutputInterface
     */
    private $output;

    public function __construct(OutputInterface $output)
    {
        $this->output = $output;
    }

    public function subscribe(ListenerProvider $listeners)
    {
        $listeners->listen(BuildEvent::class, [$this, 'write']);
    }

    public function write(BuildEvent $event)
    {
        $this->output->writeln(
            json_encode(['v' => self::VERSION, 'event' => $event->name()] + $event->payload(), self::FLAGS),
            OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET
        );
    }
}
