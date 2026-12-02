<?php
namespace WackyStudio\Flatblog\Builders;

use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Events\BuildFailed;
use WackyStudio\Flatblog\Events\BuildFinished;
use WackyStudio\Flatblog\Events\BuildStarted;
use WackyStudio\Flatblog\Events\DiagnosticRaised;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;

/**
 * One build from start to finish, told as events (docs/protocol.md).
 *
 * The whole site is built in memory first. build/ is only touched once that has
 * succeeded (and, with --strict, raised no site issue), so a failed build leaves
 * the live site as it was. Every build sends BuildStarted first and exactly one
 * of BuildFinished or BuildFailed last. Exceptions are rethrown after BuildFailed,
 * so the console reports them and sets the exit code as before.
 */
class BuildRunner
{
    /**
     * @var Builder
     */
    private $builder;
    /**
     * @var BuildFileWriter
     */
    private $writer;
    /**
     * @var BuildDiagnostics
     */
    private $diagnostics;
    /**
     * @var EventDispatcherInterface
     */
    private $events;
    /**
     * @var callable Returns monotonic seconds as a float.
     */
    private $clock;

    public function __construct(Builder $builder, BuildFileWriter $writer, BuildDiagnostics $diagnostics, EventDispatcherInterface $events, callable $clock)
    {
        $this->builder = $builder;
        $this->writer = $writer;
        $this->diagnostics = $diagnostics;
        $this->events = $events;
        $this->clock = $clock;
    }

    /**
     * @return int The exit code: 0, or 1 when --strict found site issues.
     */
    public function run(bool $strict = false, bool $dryRun = false, bool $clean = false): int
    {
        $started = ($this->clock)();

        // Each build starts clean, so one process can build many times: no file
        // metadata cached from an earlier build (Blade compares mtimes), and no
        // diagnostics carried over from it.
        clearstatcache();
        $this->diagnostics->reset();

        $this->events->dispatch(new BuildStarted($strict, $dryRun, $clean));
        $diagnosticsSent = false;

        try {
            $staged = $this->builder->stage();
            $staging = ($this->clock)() - $started;

            $this->sendDiagnostics();
            $diagnosticsSent = true;

            $siteIssues = count($this->diagnostics->siteEntries());

            $strictFailed = $strict && $siteIssues > 0;

            if (!$strictFailed) {
                $plan = $dryRun ? $this->writer->plan($staged, $clean) : $this->writer->publish($staged, $clean);
                $finished = ($this->clock)();
            }
        } catch (Throwable $exception) {
            if (!$diagnosticsSent) {
                $this->sendDiagnostics();
            }
            $this->events->dispatch(BuildFailed::exception($exception));

            throw $exception;
        }

        if ($strictFailed) {
            $this->events->dispatch(BuildFailed::strict($siteIssues));

            return 1;
        }

        $this->events->dispatch(new BuildFinished(
            $dryRun,
            $plan['write'],
            $plan['unchanged'],
            $plan['delete'],
            $siteIssues,
            count($this->diagnostics->entries()) - $siteIssues,
            $staging,
            $finished - $started - $staging,
            $finished - $started
        ));

        return 0;
    }

    private function sendDiagnostics()
    {
        foreach ($this->diagnostics->entries() as $entry) {
            $this->events->dispatch(DiagnosticRaised::fromEntry($entry));
        }
    }
}
