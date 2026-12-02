<?php
namespace WackyStudio\Flatblog\Commands;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Reporting\Reporters;

class Build
{

    /**
     * Build the site (see BuildRunner) and report it on the console, or as an
     * NDJSON event stream on stdout with --json (docs/protocol.md).
     *
     * @return int 0, or 1 when --strict found site issues. Exceptions keep the console's exit code.
     */
    public function build(OutputInterface $output, BuildRunner $runner, Reporters $reporters,
        $strict = false, $dryRun = false, $clean = false, $json = false)
    {
        if ($json) {
            // PHP's own messages outside the diagnostics collector would otherwise corrupt the stream.
            ini_set('display_errors', 'stderr');
        }

        $reporters->attach($output, (bool) $json);

        return $runner->run((bool) $strict, (bool) $dryRun, (bool) $clean);
    }

}
