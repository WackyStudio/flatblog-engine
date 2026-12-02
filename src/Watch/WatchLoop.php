<?php
namespace WackyStudio\Flatblog\Watch;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Events\Ready;
use WackyStudio\Flatblog\Events\RestartRequired;
use WackyStudio\Flatblog\Templates\CompiledViews;

/**
 * `flatblog watch --stdio`: one process, many builds, driven by NDJSON messages
 * on stdin (docs/protocol.md, "Input"). The answers are the build events.
 *
 * Every batch of messages gets at most one full build through BuildRunner, so
 * only files whose content changed are written. Messages that arrive while a
 * build runs are read together afterwards and get one follow-up build.
 *
 * A failed build (a template broken mid-edit) is reported with BuildFailed and
 * the process keeps running; the exception itself goes to stderr.
 *
 * Before a batch that changed a template, or a plain `build`, Blade's compiled
 * views are cleared, see CompiledViews.
 */
class WatchLoop
{
    const VERSION = 1;

    /**
     * @var BuildRunner
     */
    private $runner;
    /**
     * @var EventDispatcherInterface
     */
    private $events;
    /**
     * @var RestartRule
     */
    private $restartRule;
    /**
     * @var CompiledViews
     */
    private $compiledViews;

    public function __construct(BuildRunner $runner, EventDispatcherInterface $events, RestartRule $restartRule, CompiledViews $compiledViews)
    {
        $this->runner = $runner;
        $this->events = $events;
        $this->restartRule = $restartRule;
        $this->compiledViews = $compiledViews;
    }

    /**
     * @param resource $input stdin
     * @param OutputInterface $notes stderr, for rejected messages and build exceptions
     *
     * @return int The exit code: always 0 (shutdown, end of input or restart required).
     */
    public function run($input, OutputInterface $notes): int
    {
        $reader = new MessageReader($input);

        $this->events->dispatch(new Ready());

        while (($lines = $reader->read()) !== null) {
            $exitCode = $this->handle($lines, $notes);

            if ($exitCode !== null) {
                return $exitCode;
            }
        }

        return 0;
    }

    /**
     * Act on one batch of message lines.
     *
     * - `shutdown` anywhere in the batch: stop without building.
     * - a changed path that needs a new process: RestartRequired, then stop.
     * - otherwise one build when the batch holds `changed` or `build`.
     *
     * @param string[] $lines
     *
     * @return int|null The exit code when the process should stop, null to go on.
     */
    public function handle(array $lines, OutputInterface $notes)
    {
        clearstatcache();

        $build = false;
        $plainBuild = false;
        $paths = [];

        foreach ($lines as $line) {
            $message = json_decode($line, true);

            if (!is_array($message) || !isset($message['type']) || !is_string($message['type'])) {
                $this->note($notes, 'ignored a line that is not a message', $line);

                continue;
            }

            if (($message['v'] ?? null) !== self::VERSION) {
                $this->note($notes, 'ignored a message for another protocol version', $line);

                continue;
            }

            switch ($message['type']) {
                case 'shutdown':
                    return 0;
                case 'build':
                    $build = $plainBuild = true;
                    break;
                case 'changed':
                    if (!isset($message['paths']) || !is_array($message['paths'])
                        || array_filter($message['paths'], 'is_string') !== $message['paths']) {
                        $this->note($notes, 'ignored a changed message without a list of paths', $line);

                        break;
                    }
                    $build = true;
                    array_push($paths, ...array_values($message['paths']));
                    break;
                default:
                    // Unknown types are ignored, so drivers can send newer messages.
                    $this->note($notes, 'ignored a message of unknown type', $line);
            }
        }

        $restart = $this->restartRule->pathsRequiringRestart(array_values(array_unique($paths)));

        if ($restart !== []) {
            $this->events->dispatch(new RestartRequired($restart));

            return 0;
        }

        if ($build) {
            if ($plainBuild || $this->touchesTemplates($paths)) {
                $this->compiledViews->clear();
            }

            $this->build($notes);
        }

        return null;
    }

    /**
     * @param string[] $paths Site-relative or absolute.
     */
    private function touchesTemplates(array $paths): bool
    {
        foreach ($paths as $path) {
            if (strpos('/' . rtrim(str_replace('\\', '/', $path), '/') . '/', '/resources/views/') !== false) {
                return true;
            }
        }

        return false;
    }

    private function build(OutputInterface $notes)
    {
        try {
            $this->runner->run();
        } catch (Throwable $exception) {
            // BuildFailed is already on stdout; the details go to stderr.
            $notes->writeln(sprintf(
                'flatblog watch: build failed: %s: %s in %s:%d',
                get_class($exception),
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine()
            ), OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
        }
    }

    private function note(OutputInterface $notes, string $what, string $line)
    {
        $notes->writeln('flatblog watch: ' . $what . ': ' . $line, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
    }
}
