<?php
namespace WackyStudio\Flatblog\Commands;

use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\Reply;
use WackyStudio\Flatblog\Reporting\JsonStream;
use WackyStudio\Flatblog\Schema\SiteSchema;

/**
 * `flatblog schema [config|page|post]`: JSON Schema for config.yml and settings.yml.
 *
 * With a name, the schema itself (for an editor or a validator); without one,
 * all three in the usual JSON envelope. The output is always JSON, so --json
 * changes nothing.
 */
class Schema
{
    public function __invoke(OutputInterface $output, SiteSchema $schema, $name = null, $json = false)
    {
        $reply = new Reply($output, 'schema', true);

        return $reply->guard(function () use ($reply, $schema, $output, $name) {
            $all = $schema->all();

            if ($name === null) {
                $reply->document(true, ['schemas' => $all]);

                return 0;
            }

            if (!isset($all[$name])) {
                throw new CliError('unknown-schema', "There is no schema \"{$name}\".", 'Use config, page or post.');
            }

            $output->writeln(json_encode($all[$name], JsonStream::FLAGS | JSON_PRETTY_PRINT), OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);

            return 0;
        });
    }
}
