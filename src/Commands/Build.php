<?php
namespace WackyStudio\Flatblog\Commands;

use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Builders\BuildRunner;
use WackyStudio\Flatblog\Reporting\Reporters;
use WackyStudio\Flatblog\Vite\ViteMode;

class Build
{

    /**
     * Build the site (see BuildRunner) and report it on the console, or as an
     * NDJSON event stream on stdout with --json (docs/protocol.md).
     *
     * `--changed <path>…` names what an external watcher saw change. It is
     * accepted so watchers can use it now; the build is still a full one, and
     * only files whose content changed are written.
     *
     * `--vite=dev` lets `@vite(...)` point at the Vite dev server named in the hot
     * file. Without it (or with `--vite=build`) the hot file is ignored and Vite's
     * manifest is used.
     *
     * @return int 0, or 1 when --strict found site issues. Exceptions keep the console's exit code.
     */
    public function build(OutputInterface $output, BuildRunner $runner, Reporters $reporters, ViteMode $viteMode,
        $strict = false, $dryRun = false, $clean = false, $json = false, $changed = false, $paths = [], $vite = null)
    {
        $viteMode->set($vite);

        if (!$changed && $paths !== []) {
            throw new InvalidArgumentException('Paths are only accepted after --changed.');
        }

        if ($json) {
            // PHP's own messages outside the diagnostics collector would otherwise corrupt the stream.
            ini_set('display_errors', 'stderr');
        }

        $reporters->attach($output, (bool) $json);

        return $runner->run((bool) $strict, (bool) $dryRun, (bool) $clean);
    }

}
