<?php
namespace WackyStudio\Flatblog\Commands;

use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Diagnostics\DiagnosticsSummary;

class Build
{

    public function build(OutputInterface $output, Builder $builder, BuildDiagnostics $diagnostics, DiagnosticsSummary $summary)
    {
        $output->writeln('Building...');
        $builder->build();
        $output->writeln('<info>Finished</info>');
        $summary->write($diagnostics, $output);
    }

}