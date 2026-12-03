<?php
namespace WackyStudio\Flatblog\Commands;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Cli\Explainer;
use WackyStudio\Flatblog\Cli\Reply;

/**
 * `flatblog explain <path>`: which outputs a source file affects.
 */
class Explain
{
    public function __invoke($path, OutputInterface $output, Explainer $explainer, $json = false)
    {
        $reply = new Reply($output, 'explain', (bool) $json);

        return $reply->guard(function () use ($reply, $explainer, $output, $path) {
            $answer = $explainer->explain($path);

            if ($reply->isJson()) {
                $reply->document(true, $answer);

                return 0;
            }

            $output->writeln('<info>' . Reply::escape($answer['path']) . "</info> ({$answer['kind']})");

            if ($answer['all']) {
                $output->writeln('  affects every output');
            }
            foreach ($answer['outputs'] as $item) {
                $output->writeln('  → ' . Reply::escape($item['output']) . ($item['url'] !== null ? '  ' . Reply::escape($item['url']) : '') . '  (' . Reply::escape($item['reason']) . ')');
            }
            foreach ($answer['sources'] ?? [] as $item) {
                $output->writeln('  ← ' . Reply::escape($item['source'] ?? 'every post') . '  ⇒ ' . Reply::escape($item['output']) . ($item['template'] !== null ? "  (view {$item['template']})" : ''));
            }
            foreach ($answer['referencedBy'] ?? [] as $settings) {
                $output->writeln('  used in ' . Reply::escape($settings));
            }
            if ($answer['note'] !== null) {
                $output->writeln('  ' . Reply::escape($answer['note']));
            }

            return 0;
        });
    }
}
