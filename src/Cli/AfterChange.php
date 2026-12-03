<?php
namespace WackyStudio\Flatblog\Cli;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Check\Diagnostic;
use WackyStudio\Flatblog\Check\SiteChecker;
use WackyStudio\Flatblog\Commands\Check;

/**
 * How every command that changes the site ends: run `check`, and show
 * `git status --short` when the site is in a git repository, so every change
 * can be reviewed and undone. Also the shared answer shape of those commands.
 */
class AfterChange
{
    public function __construct(private SiteChecker $checker, private GitStatus $git)
    {
    }

    /**
     * @param array    $changes  Each `action` (create, delete, copy, edit) and `path`.
     * @param string[] $warnings What the user should know about the change.
     * @param array    $extra    More top-level fields for the JSON answer.
     *
     * @return int 1 when the site has errors after the change, else 0.
     */
    public function finish(Reply $reply, OutputInterface $output, array $changes, array $warnings = [], array $extra = []): int
    {
        $result = $this->checker->run();
        $git = $this->git->lines();
        $exit = Diagnostic::count($result['diagnostics'])['errors'] > 0 ? 1 : 0;

        if ($reply->isJson()) {
            $reply->document($exit === 0, ['dryRun' => false] + $extra + [
                'changes' => $changes,
                'warnings' => $warnings,
                'check' => Check::summary($result),
                'git' => $git,
            ]);

            return $exit;
        }

        self::writeChanges($output, $changes, $warnings);
        Check::write($output, $result);

        if ($git !== null) {
            $output->writeln($git === [] ? 'git status: clean' : 'git status (review with git diff, undo with git restore / git clean):');
            foreach (array_slice($git, 0, 20) as $line) {
                $output->writeln('  ' . Reply::escape($line));
            }
            if (count($git) > 20) {
                $output->writeln('  … ' . (count($git) - 20) . ' more (git status --short)');
            }
        }

        return $exit;
    }

    /**
     * The answer of a dry run: what would change, nothing changed, exit 0.
     */
    public function dryRun(Reply $reply, OutputInterface $output, array $changes, array $warnings, array $extra, string $again): int
    {
        if ($reply->isJson()) {
            $reply->document(true, ['dryRun' => true] + $extra + ['changes' => $changes, 'warnings' => $warnings, 'check' => null, 'git' => null]);

            return 0;
        }

        $output->writeln('<comment>Dry run: nothing was changed.</comment>');
        self::writeChanges($output, $changes, $warnings);
        $output->writeln($again);

        return 0;
    }

    private static function writeChanges(OutputInterface $output, array $changes, array $warnings)
    {
        foreach ($changes as $change) {
            $output->writeln(sprintf('  %-7s %s%s', $change['action'], Reply::escape($change['path']), isset($change['detail']) ? '  (' . Reply::escape($change['detail']) . ')' : ''));
        }
        foreach ($warnings as $warning) {
            $output->writeln('  <comment>! ' . Reply::escape($warning) . '</comment>');
        }
    }
}
