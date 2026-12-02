<?php
namespace WackyStudio\Flatblog\Builders;

use Psr\Container\ContainerInterface;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Output\BuildOutput;

class Builder
{
    /**
     * Builders that return rendered pages keyed by URL.
     */
    private $buildersWithContentToBeWritten = [
        PagesBuilder::class,
        PostsBuilder::class,
    ];

    /**
     * Builders that return files keyed by their path in build/.
     */
    private $buildersWithOwnFiles = [
        ImageFolderBuilder::class,
        SitemapBuilder::class,
        MediaFolderBuilder::class,
    ];

    /**
     * @var BuildFileWriter
     */
    private $fileWriter;
    /**
     * @var ContainerInterface
     */
    private $container;

    public function __construct(BuildFileWriter $fileWriter, ContainerInterface $container)
    {
        $this->fileWriter = $fileWriter;
        $this->container = $container;
    }

    /**
     * Build the site and publish it to build/.
     *
     * @return array The applied plan, see BuildFileWriter::plan().
     */
    public function build(bool $clean = false)
    {
        return $this->fileWriter->publish($this->stage(), $clean);
    }

    /**
     * Run every builder and collect the output in memory. build/ is not touched.
     */
    public function stage(): BuildOutput
    {
        $output = new BuildOutput();

        $output->putPages(collect($this->buildersWithContentToBeWritten)
            ->flatMap(function ($builderClass) {
                return ( $this->container->get($builderClass) )->build();
            })
            ->toArray());

        foreach ($this->buildersWithOwnFiles as $builderClass) {
            $output->putFiles(( $this->container->get($builderClass) )->build());
        }

        return $output;
    }

}
