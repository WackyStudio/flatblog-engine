<?php
namespace WackyStudio\Flatblog\Cli;

/**
 * `git status --short` for the site, so every change a command made can be
 * reviewed and undone. Null when the site is not in a git work tree or git is
 * not installed.
 */
class GitStatus
{
    /**
     * @var ProcessRunner
     */
    private $runner;
    /**
     * @var string
     */
    private $root;

    public function __construct(ProcessRunner $runner, string $root)
    {
        $this->runner = $runner;
        $this->root = $root;
    }

    /**
     * @return string[]|null One line per changed path, relative to the site root.
     */
    public function lines(): ?array
    {
        $inside = $this->runner->run(['git', 'rev-parse', '--is-inside-work-tree'], $this->root);

        if ($inside === null || $inside[0] !== 0 || trim($inside[1]) !== 'true') {
            return null;
        }

        // quotePath=false keeps æ, ø and å readable instead of octal escapes.
        $status = $this->runner->run(['git', '-c', 'core.quotePath=false', 'status', '--short', '--', '.'], $this->root);

        if ($status === null || $status[0] !== 0) {
            return null;
        }

        return array_values(array_filter(explode("\n", rtrim($status[1], "\n")), function ($line) {
            return $line !== '';
        }));
    }
}
