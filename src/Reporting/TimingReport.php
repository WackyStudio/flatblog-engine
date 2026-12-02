<?php
namespace WackyStudio\Flatblog\Reporting;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Events\BuildFinished;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Events\Subscriber;

/**
 * With -v: where the time went and what happened to build/.
 */
class TimingReport implements Subscriber
{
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
        // After the diagnostics summary.
        $listeners->listen(BuildFinished::class, [$this, 'finished'], -10);
    }

    public function finished(BuildFinished $event)
    {
        if (!$this->output->isVerbose()) {
            return;
        }

        $this->output->writeln('');
        $this->output->writeln(sprintf(
            ' <fg=gray>Timings: render %.2f s · %s %.2f s · total %.2f s</>',
            $event->stageSeconds,
            $event->dryRun ? 'plan' : 'publish',
            $event->publishSeconds,
            $event->totalSeconds
        ));
        $this->output->writeln(sprintf(
            ' <fg=gray>Files: %d %s · %d unchanged · %d %s</>',
            count($event->written),
            $event->dryRun ? 'to write' : 'written',
            count($event->unchanged),
            count($event->deleted),
            $event->dryRun ? 'to delete' : 'deleted'
        ));
    }
}
