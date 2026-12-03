<?php
namespace WackyStudio\Flatblog\Commands;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Check\Diagnostic;
use WackyStudio\Flatblog\Check\SiteChecker;
use WackyStudio\Flatblog\Cli\Reply;

class Check
{
    /**
     * Validate the site without writing to build/ (docs/cli.md).
     *
     * @return int 1 on errors, or with --strict on any site issue; otherwise 0.
     */
    public function __invoke(OutputInterface $output, SiteChecker $checker, $strict = false, $json = false)
    {
        $reply = new Reply($output, 'check', (bool) $json);

        return $reply->guard(function () use ($reply, $checker, $output, $strict) {
            $result = $checker->run();
            $exit = self::exitCode($result, (bool) $strict);

            if ($reply->isJson()) {
                $reply->document($exit === 0, ['strict' => (bool) $strict] + self::summary($result));

                return $exit;
            }

            self::write($output, $result);

            return $exit;
        });
    }

    public static function exitCode(array $result, bool $strict): int
    {
        $counts = Diagnostic::count($result['diagnostics']);

        return $counts['errors'] > 0 || ($strict && $counts['warnings'] > 0) ? 1 : 0;
    }

    /**
     * The check part of every JSON answer (check, and mutating commands).
     */
    public static function summary(array $result): array
    {
        return Diagnostic::count($result['diagnostics']) + [
            'staged' => $result['staged'],
            'files' => $result['files'],
            'diagnostics' => $result['diagnostics'],
        ];
    }

    /**
     * Human lines for a check result: site issues always, engine issues with -v.
     */
    public static function write(OutputInterface $output, array $result)
    {
        $verbose = $output->isVerbose();

        foreach ($result['diagnostics'] as $diagnostic) {
            if ($diagnostic['origin'] !== 'site' && !$verbose) {
                continue;
            }

            $tag = $diagnostic['severity'] === 'error' ? 'error' : 'comment';
            $count = $diagnostic['count'] > 1 ? " ×{$diagnostic['count']}" : '';
            $pages = $diagnostic['pages'] === [] ? '' : ' (' . implode(', ', array_slice($diagnostic['pages'], 0, 3)) . (count($diagnostic['pages']) > 3 ? ', …' : '') . ')';

            $output->writeln(sprintf('<%s>%s</%s> %s  %s%s%s',
                $tag, str_pad($diagnostic['severity'], 11), $tag,
                Reply::escape($diagnostic['location']),
                Reply::escape($diagnostic['message']), $count, Reply::escape($pages)
            ));
            $output->writeln('            ' . Reply::escape($diagnostic['hint']) . " [{$diagnostic['code']}]");
        }

        $counts = Diagnostic::count($result['diagnostics']);
        $line = sprintf('check: %d %s, %d %s', $counts['errors'], $counts['errors'] === 1 ? 'error' : 'errors', $counts['warnings'], $counts['warnings'] === 1 ? 'warning' : 'warnings');

        if ($counts['engine'] > 0) {
            $line .= sprintf(' · %d engine/vendor %s%s', $counts['engine'], $counts['engine'] === 1 ? 'issue' : 'issues', $verbose ? '' : ' (-v to list)');
        }

        $line .= $result['staged']
            ? sprintf(' · a build would produce %d files · build/ not touched', $result['files'])
            : ' · not staged: fix the errors first';

        $output->writeln($line);
    }
}
