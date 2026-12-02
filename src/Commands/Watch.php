<?php
namespace WackyStudio\Flatblog\Commands;

use InvalidArgumentException;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Reporting\Reporters;
use WackyStudio\Flatblog\Watch\WatchLoop;

class Watch
{

    /**
     * Keep running and build on request: NDJSON messages on stdin, build events
     * as NDJSON on stdout (docs/protocol.md). For drivers such as the Vite plugin.
     *
     * @return int 0 on shutdown, end of input or when a restart is required.
     */
    public function watch(OutputInterface $output, WatchLoop $loop, Reporters $reporters, $stdio = false)
    {
        if (!$stdio) {
            throw new InvalidArgumentException('watch needs --stdio: it is driven by messages on stdin (docs/protocol.md).');
        }

        // stdout carries only events.
        ini_set('display_errors', 'stderr');

        $reporters->attach($output, true);

        $notes = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        return $loop->run(fopen('php://stdin', 'r'), $notes);
    }

}
