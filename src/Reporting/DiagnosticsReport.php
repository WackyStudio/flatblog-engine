<?php
namespace WackyStudio\Flatblog\Reporting;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;
use WackyStudio\Flatblog\Events\BuildFailed;
use WackyStudio\Flatblog\Events\BuildFinished;
use WackyStudio\Flatblog\Events\BuildStarted;
use WackyStudio\Flatblog\Events\DiagnosticRaised;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Events\Subscriber;

/**
 * The end-of-build report: `Build finished · N files · X s`, then the
 * diagnostics summary (DiagnosticsSummary's format), built from events.
 *
 * A failed build gets the summary without the header. A dry run gets no
 * header either; ConsoleProgress prints its plan instead.
 */
class DiagnosticsReport implements Subscriber
{
    /**
     * @var DiagnosticsSummary
     */
    private $summary;
    /**
     * @var OutputInterface
     */
    private $output;
    /**
     * @var array[]
     */
    private $entries = [];

    public function __construct(DiagnosticsSummary $summary, OutputInterface $output)
    {
        $this->summary = $summary;
        $this->output = $output;
    }

    public function subscribe(ListenerProvider $listeners)
    {
        $listeners->listen(BuildStarted::class, [$this, 'started']);
        $listeners->listen(DiagnosticRaised::class, [$this, 'diagnostic']);
        $listeners->listen(BuildFinished::class, [$this, 'finished']);
        $listeners->listen(BuildFailed::class, [$this, 'failed']);
    }

    public function started(BuildStarted $event)
    {
        $this->entries = [];
    }

    public function diagnostic(DiagnosticRaised $event)
    {
        $this->entries[] = $event->entry();
    }

    public function finished(BuildFinished $event)
    {
        if (!$event->dryRun) {
            $this->output->writeln(sprintf(
                '<info>Build finished</info> · %d %s · %.2f s',
                $event->files(),
                $event->files() === 1 ? 'file' : 'files',
                $event->totalSeconds
            ));
        }

        $this->summary->writeEntries($this->entries, $this->output);
    }

    public function failed(BuildFailed $event)
    {
        $this->summary->writeEntries($this->entries, $this->output);
    }
}
