<?php
namespace WackyStudio\Flatblog\Diagnostics;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints what BuildDiagnostics collected. Prints nothing for a clean build.
 *
 * Site issues are listed in full. Engine and vendor deprecations collapse to
 * one line unless the output is verbose (-v).
 */
class DiagnosticsSummary
{
    const PAGES_SHOWN = 3;

    public function write(BuildDiagnostics $diagnostics, OutputInterface $output)
    {
        $this->writeEntries($diagnostics->entries(), $output);
    }

    /**
     * @param array[] $entries In the shape of BuildDiagnostics::entries().
     */
    public function writeEntries(array $entries, OutputInterface $output)
    {
        $site = [];
        $engine = [];
        $engineDeprecations = [];

        foreach ($entries as $entry) {
            if ($entry['site']) {
                $site[] = $entry;
            } elseif ($this->isDeprecation($entry['severity'])) {
                $engineDeprecations[] = $entry;
            } else {
                $engine[] = $entry;
            }
        }

        if ($site !== []) {
            $this->writeGroup($output, $site, 'site');
        }

        if ($engine !== []) {
            $this->writeGroup($output, $engine, 'engine/vendor');
        }

        if ($engineDeprecations !== []) {
            if ($output->isVerbose()) {
                $this->writeGroup($output, $engineDeprecations, 'engine/vendor');
            } else {
                $output->writeln('');
                $output->writeln(sprintf(
                    ' <fg=gray>· %d %s in engine/vendor code (run with -v to list)</>',
                    count($engineDeprecations),
                    count($engineDeprecations) === 1 ? 'deprecation' : 'deprecations'
                ));
            }
        }
    }

    private function writeGroup(OutputInterface $output, array $entries, $origin)
    {
        $occurrences = array_sum(array_column($entries, 'count'));
        $kind = $this->kind($entries);

        $output->writeln('');
        $output->writeln(sprintf(
            ' <comment>! %d %s %s%s (%d %s)</comment>',
            count($entries),
            $origin,
            $kind,
            count($entries) === 1 ? '' : 's',
            $occurrences,
            $occurrences === 1 ? 'occurrence' : 'occurrences'
        ));

        foreach ($entries as $entry) {
            $output->writeln('');
            $output->writeln(sprintf(
                '   %s%s   <comment>×%d</comment>',
                $this->label($entry['severity'], $kind),
                OutputFormatter::escape($entry['message']),
                $entry['count']
            ));
            $output->writeln('     <info>' . OutputFormatter::escape($entry['location']) . '</info>');

            if ($entry['pages'] !== []) {
                $output->writeln('     ' . OutputFormatter::escape($this->pages($entry['pages'])));
            }
        }
    }

    private function pages(array $pages)
    {
        $shown = implode(', ', array_slice($pages, 0, self::PAGES_SHOWN));
        $more = count($pages) - self::PAGES_SHOWN;

        return $more > 0 ? "{$shown} … +{$more} more" : $shown;
    }

    /**
     * "warning" when every entry is a warning, and so on; "issue" for a mix.
     */
    private function kind(array $entries)
    {
        $kinds = array_unique(array_map(function ($entry) {
            return $this->severityName($entry['severity']);
        }, $entries));

        return count($kinds) === 1 ? reset($kinds) : 'issue';
    }

    private function label($severity, $kind)
    {
        return $kind === 'issue' ? ucfirst($this->severityName($severity)) . ': ' : '';
    }

    private function severityName($severity)
    {
        if ($this->isDeprecation($severity)) {
            return 'deprecation';
        }

        return in_array($severity, [E_NOTICE, E_USER_NOTICE], true) ? 'notice' : 'warning';
    }

    private function isDeprecation($severity)
    {
        return in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true);
    }
}
