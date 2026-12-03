<?php
namespace WackyStudio\Flatblog\Commands;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Agents\AgentKit;

class AgentsInit
{
    /**
     * Write AGENTS.md, CLAUDE.md and the Claude Code skill into the site
     * (docs/cli.md). Existing files are kept unless --force is given.
     *
     * With --json: one JSON document on stdout, `{"v":1,"command":"agents:init","ok":true,"files":[{"path","status"}],"hints":[…]}`,
     * or `"ok":false` with an `error` and exit code 1.
     *
     * @return int 0, or 1 outside a site.
     */
    public function __invoke(OutputInterface $output, AgentKit $agentKit, $force = false, $json = false)
    {
        if (!$agentKit->isSite()) {
            $error = [
                'code' => 'not-a-site',
                'message' => 'No config.yml here, so this is not a flatblog site.',
                'hint' => 'Run the command in the site root, the folder that holds config.yml.',
            ];

            if ($json) {
                $output->writeln($this->encode(['ok' => false, 'error' => $error]));
            } else {
                $output->writeln("<error>{$error['message']}</error> {$error['hint']}");
            }

            return 1;
        }

        $files = $agentKit->install((bool) $force);
        $hints = $this->hints($files);

        if ($json) {
            $output->writeln($this->encode(['ok' => true, 'files' => $files, 'hints' => $hints]));

            return 0;
        }

        foreach ($files as $file) {
            $output->writeln(sprintf(' %-12s %s', $file['status'], $file['path']));
        }

        foreach ($hints as $hint) {
            $output->writeln('');
            $output->writeln(" <comment>{$hint}</comment>");
        }

        return 0;
    }

    private function hints(array $files): array
    {
        $skipped = array_column(array_filter($files, function ($file) {
            return $file['status'] === AgentKit::SKIPPED;
        }), 'path');

        if ($skipped === []) {
            return [];
        }

        $hints = ['Kept existing ' . implode(', ', $skipped) . '. Run again with --force to replace ' . (count($skipped) === 1 ? 'it' : 'them') . '.'];

        if (in_array('CLAUDE.md', $skipped, true)) {
            $hints[] = 'Or add a line `@AGENTS.md` to your CLAUDE.md, so Claude Code reads AGENTS.md too.';
        }

        return $hints;
    }

    private function encode(array $result): string
    {
        return json_encode(['v' => 1, 'command' => 'agents:init'] + $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
