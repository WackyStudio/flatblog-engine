<?php
namespace WackyStudio\Flatblog\Reporting;

use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;
use WackyStudio\Flatblog\Events\ListenerProvider;

/**
 * Attaches the listeners for one command run. They need the console output,
 * which only exists once the command runs, so they cannot be wired up front.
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

    public function __construct(ListenerProvider $listeners, DiagnosticsSummary $summary)
    {
        $this->listeners = $listeners;
        $this->summary = $summary;
    }

    public function attach(OutputInterface $output, bool $json)
    {
        if ($json) {
            $this->listeners->subscribe(new JsonStream($output));

            return;
        }

        $this->listeners->subscribe(new ConsoleProgress($output, $this->isTerminal($output)));
        $this->listeners->subscribe(new DiagnosticsReport($this->summary, $output));
        $this->listeners->subscribe(new TimingReport($output));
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
