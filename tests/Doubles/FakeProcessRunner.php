<?php
namespace WackyStudio\Flatblog\Tests\Doubles;

use WackyStudio\Flatblog\Cli\ProcessRunner;

/**
 * Records commands instead of running them. Answers git as a repository with
 * the given status lines, or as "not a repository" when there are none.
 */
class FakeProcessRunner extends ProcessRunner
{
    public $commands = [];

    public function __construct(private ?array $status = null)
    {
    }

    public function run(array $command, string $cwd): ?array
    {
        $this->commands[] = [$command, $cwd];

        if ($this->status === null) {
            return [128, '', 'fatal: not a git repository'];
        }

        if (in_array('rev-parse', $command, true)) {
            return [0, "true\n", ''];
        }

        return [0, implode("\n", $this->status) . "\n", ''];
    }
}
