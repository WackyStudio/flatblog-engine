<?php
namespace WackyStudio\Flatblog\Events;

/**
 * The build succeeded. Ends the event stream of a build, like BuildFailed.
 *
 * For --dry-run, written and deleted are what publishing would have done;
 * nothing was written.
 */
final class BuildFinished implements BuildEvent
{
    /**
     * @param string[] $written   Paths relative to build/.
     * @param string[] $unchanged Paths relative to build/.
     * @param string[] $deleted   Paths relative to build/.
     * @param float    $stageSeconds   Reading content and rendering everything in memory.
     * @param float    $publishSeconds Comparing with and writing to build/ (planning only for --dry-run).
     */
    public function __construct(
        public readonly bool $dryRun,
        public readonly array $written,
        public readonly array $unchanged,
        public readonly array $deleted,
        public readonly int $siteIssues,
        public readonly int $engineIssues,
        public readonly float $stageSeconds,
        public readonly float $publishSeconds,
        public readonly float $totalSeconds
    ) {
    }

    /**
     * Every file this build produces, written or unchanged.
     */
    public function files(): int
    {
        return count($this->written) + count($this->unchanged);
    }

    public function name(): string
    {
        return 'BuildFinished';
    }

    public function payload(): array
    {
        return [
            'dryRun' => $this->dryRun,
            'files' => $this->files(),
            'written' => count($this->written),
            'unchanged' => count($this->unchanged),
            'deleted' => count($this->deleted),
            'diagnostics' => ['site' => $this->siteIssues, 'engine' => $this->engineIssues],
            'timings' => [
                'stageMs' => $this->milliseconds($this->stageSeconds),
                'publishMs' => $this->milliseconds($this->publishSeconds),
                'totalMs' => $this->milliseconds($this->totalSeconds),
            ],
        ];
    }

    private function milliseconds(float $seconds): float
    {
        return round($seconds * 1000, 1);
    }
}
