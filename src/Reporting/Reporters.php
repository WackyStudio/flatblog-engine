<?php
namespace WackyStudio\Flatblog\Reporting;

use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Events\Subscriber;

/**
 * Attaches the listeners for one command run. They need the console output,
 * which only exists once the command runs, so they cannot be wired up front.
 *
 * Attaching again replaces what was attached before instead of adding a second
 * set, so a long-running process (watch) never piles up listeners.
 *
 * - Human mode: ConsoleProgress, DiagnosticsReport, TimingReport.
 * - `--json`: JsonStream only. stdout carries nothing but the event stream;
 *   uncaught exceptions are still rendered on stderr by the console.
 */
class Reporters
{
    /**
     * @var ListenerProvider
     */
    private $listeners;
    /**
     * @var DiagnosticsSummary
     */
    private $summary;
    /**
     * @var Subscriber[] What attach() subscribed last.
     */
    private $attached = [];

    public function __construct(ListenerProvider $listeners, DiagnosticsSummary $summary)
    {
        $this->listeners = $listeners;
        $this->summary = $summary;
    }

    public function attach(OutputInterface $output, bool $json)
    {
        foreach ($this->attached as $subscriber) {
            $this->listeners->unsubscribe($subscriber);
        }

        $this->attached = $json
            ? [new JsonStream($output)]
            : [
                new ConsoleProgress($output, $this->isTerminal($output)),
                new DiagnosticsReport($this->summary, $output),
                new TimingReport($output),
            ];

        foreach ($this->attached as $subscriber) {
            $this->listeners->subscribe($subscriber);
        }
    }

    /**
     * The progress counter goes where Symfony's ProgressBar draws it: stderr for the console.
     * It needs a terminal that can redraw a line (a decorated output); otherwise every
     * redraw would print a new line.
     */
    private function isTerminal(OutputInterface $output): bool
    {
        if ($output instanceof ConsoleOutputInterface) {
            $output = $output->getErrorOutput();
        }

        return $output instanceof StreamOutput && $output->isDecorated() && stream_isatty($output->getStream());
    }
}
