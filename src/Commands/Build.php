<?php
namespace WackyStudio\Flatblog\Commands;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;

class Build
{

    /**
     * The whole site is built in memory first. build/ is only touched once that has
     * succeeded (and, with --strict, raised no site issue), so a failed build leaves
     * the live site as it was.
     */
    public function build(OutputInterface $output, Builder $builder, BuildFileWriter $writer, BuildDiagnostics $diagnostics, DiagnosticsSummary $summary,
        $strict = false, $dryRun = false, $clean = false)
    {
        $output->writeln('Building...');
        $staged = $builder->stage();

        if ($strict && $diagnostics->siteEntries() !== []) {
            $summary->write($diagnostics, $output);
            $output->writeln('');
            $output->writeln(sprintf(
                '<error>Strict build failed: %d site %s. build/ was not changed.</error>',
                count($diagnostics->siteEntries()),
                count($diagnostics->siteEntries()) === 1 ? 'issue' : 'issues'
            ));

            return 1;
        }

        if ($dryRun) {
            $plan = $writer->plan($staged, $clean);
            $output->writeln(sprintf(
                '<info>Dry run:</info> would write %d, delete %d, leave %d unchanged. Nothing was written.',
                count($plan['write']),
                count($plan['delete']),
                count($plan['unchanged'])
            ));

            if ($output->isVerbose()) {
                foreach ($plan['write'] as $path) {
                    $output->writeln("  write  build/{$path}");
                }
                foreach ($plan['delete'] as $path) {
                    $output->writeln("  delete build/{$path}");
                }
            }

            $summary->write($diagnostics, $output);

            return 0;
        }

        $writer->publish($staged, $clean);
        $output->writeln('<info>Finished</info>');
        $summary->write($diagnostics, $output);

        return 0;
    }

}
