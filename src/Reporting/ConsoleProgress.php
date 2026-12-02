<?php
namespace WackyStudio\Flatblog\Reporting;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Events\BuildFailed;
use WackyStudio\Flatblog\Events\BuildFinished;
use WackyStudio\Flatblog\Events\BuildStarted;
use WackyStudio\Flatblog\Events\ListenerProvider;
use WackyStudio\Flatblog\Events\PageRendered;
use WackyStudio\Flatblog\Events\Subscriber;

/**
 * Human progress: "Building...", a live page counter on a terminal, the dry-run
 * plan and the strict failure line. -q silences it all (the console output does).
 *
 * The counter is only drawn on an interactive terminal, never in logs or CI.
 */
class ConsoleProgress implements Subscriber
{
    /**
     * @var OutputInterface
     */
    private $output;
    /**
     * @var bool
     */
    private $interactive;
    /**
     * @var ProgressBar|null
     */
    private $bar;

    public function __construct(OutputInterface $output, bool $interactive)
    {
        $this->output = $output;
        $this->interactive = $interactive;
    }

    public function subscribe(ListenerProvider $listeners)
    {
        $listeners->listen(BuildStarted::class, [$this, 'started']);
        $listeners->listen(PageRendered::class, [$this, 'pageRendered']);
        // Clear the counter before anyone else writes the end of the build.
        $listeners->listen(BuildFinished::class, [$this, 'clearBar'], 100);
        $listeners->listen(BuildFailed::class, [$this, 'clearBar'], 100);
        $listeners->listen(BuildFinished::class, [$this, 'dryRun'], 10);
        // After the diagnostics summary, as before Wave 3.
        $listeners->listen(BuildFailed::class, [$this, 'failed'], -100);
    }

    public function started(BuildStarted $event)
    {
        $this->output->writeln('Building...');

        if ($this->interactive && !$this->output->isQuiet()) {
            $this->bar = new ProgressBar($this->output);
            $this->bar->setFormat(' %current% pages rendered  %elapsed%');
            $this->bar->start();
        }
    }

    public function pageRendered(PageRendered $event)
    {
        if ($this->bar !== null) {
            $this->bar->advance();
        }
    }

    public function clearBar()
    {
        if ($this->bar !== null) {
            $this->bar->clear();
            $this->bar = null;
        }
    }

    public function dryRun(BuildFinished $event)
    {
        if (!$event->dryRun) {
            return;
        }

        $this->output->writeln(sprintf(
            '<info>Dry run:</info> would write %d, delete %d, leave %d unchanged. Nothing was written.',
            count($event->written),
            count($event->deleted),
            count($event->unchanged)
        ));

        if ($this->output->isVerbose()) {
            foreach ($event->written as $path) {
                $this->output->writeln('  write  build/' . OutputFormatter::escape($path));
            }
            foreach ($event->deleted as $path) {
                $this->output->writeln('  delete build/' . OutputFormatter::escape($path));
            }
        }
    }

    public function failed(BuildFailed $event)
    {
        if ($event->reason === BuildFailed::STRICT) {
            $this->output->writeln('');
            $this->output->writeln('<error>' . OutputFormatter::escape($event->message) . '</error>');
        }
    }
}
