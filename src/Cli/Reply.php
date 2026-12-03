<?php
namespace WackyStudio\Flatblog\Cli;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use WackyStudio\Flatblog\Reporting\JsonStream;

/**
 * How one CLI command answers (docs/cli.md, docs/cli-json.md).
 *
 * With --json: exactly one JSON document on stdout, on one line, always with
 * `v`, `command` and `ok`. Without: human lines. Refusals (CliError) become
 * `{"ok": false, "error": {...}}` or a short message on stderr; both exit 1.
 */
final class Reply
{
    const VERSION = 1;

    public function __construct(private OutputInterface $output, private string $command, private bool $json)
    {
    }

    public function isJson(): bool
    {
        return $this->json;
    }

    /**
     * Run a command body and turn refusals into an answer.
     *
     * @param callable(): int $body
     */
    public function guard(callable $body): int
    {
        try {
            return $body();
        } catch (CliError $error) {
            return $this->fail($error);
        } catch (Throwable $exception) {
            if (!$this->json) {
                throw $exception;
            }

            // Paths in JSON are site-relative; the site root is where flatblog runs.
            $message = str_replace(rtrim((string) getcwd(), '/') . '/', '', $exception->getMessage());

            return $this->fail(new CliError('exception', get_class($exception) . ': ' . $message, 'Run flatblog check for details.'));
        }
    }

    /**
     * @param array $fields Everything after `v`, `command` and `ok`.
     */
    public function document(bool $ok, array $fields)
    {
        $this->output->writeln(
            json_encode(['v' => self::VERSION, 'command' => $this->command, 'ok' => $ok] + $fields, JsonStream::FLAGS),
            OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET
        );
    }

    /**
     * A human line (ignored with --json).
     */
    public function line(string $text = '')
    {
        if (!$this->json) {
            $this->output->writeln($text);
        }
    }

    public static function escape(string $text): string
    {
        return OutputFormatter::escape($text);
    }

    private function fail(CliError $error): int
    {
        if ($this->json) {
            $this->document(false, ['error' => $error->toArray()]);

            return 1;
        }

        $stderr = $this->output instanceof ConsoleOutputInterface ? $this->output->getErrorOutput() : $this->output;
        $stderr->writeln('<error>' . self::escape($error->getMessage()) . '</error>');
        if ($error->hint !== null) {
            $stderr->writeln('  ' . self::escape($error->hint));
        }

        return 1;
    }
}
