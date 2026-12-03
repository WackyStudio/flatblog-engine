<?php
namespace WackyStudio\Flatblog\Cli;

/**
 * Runs an external program (today only git) with an argument list, never a
 * shell string. Injected, so tests can replace it.
 */
class ProcessRunner
{
    /**
     * @param string[] $command The program and its arguments.
     *
     * @return array{0: int, 1: string, 2: string}|null [exit code, stdout, stderr], or null when it can't be started.
     */
    public function run(array $command, string $cwd): ?array
    {
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);

        if (!is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), (string) $stdout, (string) $stderr];
    }
}
