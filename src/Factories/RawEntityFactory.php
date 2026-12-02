<?php
namespace WackyStudio\Flatblog\Factories;

use Carbon\CarbonImmutable;
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Entities\RawEntity;
use WackyStudio\Flatblog\Parsers\ContentParserManager;
use WackyStudio\Flatblog\Settings\SettingsParser;
use WackyStudio\Flatblog\Filesystem\Listing;

class RawEntityFactory
{

    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var SettingsParser
     */
    private $settingsParser;
    /**
     * @var ContentParserManager
     */
    private $contentParserManager;
    /**
     * @var BuildDiagnostics|null
     */
    private $diagnostics;

    public function __construct(Filesystem $filesystem, SettingsParser $settingsParser, ContentParserManager $contentParserManager, ?BuildDiagnostics $diagnostics = null)
    {
        $this->filesystem = $filesystem;
        $this->settingsParser = $settingsParser;
        $this->contentParserManager = $contentParserManager;
        $this->diagnostics = $diagnostics;
    }

    /**
     * Get raw file entities for a root directory
     *
     * @param $directory
     *
     * @return array
     */
    public function getEntitiesForDirectory($directory)
    {
        return collect(Listing::contents($this->filesystem, $directory, true))
            ->filter(function ($item) {
                // Filter files from directories
                return $item['type'] !== 'dir';
            })
            ->groupBy(function ($item) {
                // Group files with same directory
                return $item['dirname'];
            })
            ->filter(function ($item) {
                // Filter directories that doesn't have a settings.yml file
                return $item->contains(function ($file) {
                    return $file['basename'] == 'settings.yml';
                });
            })
            ->flatMap(function ($item, $key) {
                // Map directories with files for entities into RawEntity objects
                $settingsFile = $this->getSettingsFileFromFilesArray($item);
                $settingsFileWithParsedContent = $this->parse($settingsFile, $key);

                return [
                    new RawEntity(
                        $key,
                        $settingsFileWithParsedContent,
                        CarbonImmutable::createFromTimestamp($settingsFile['timestamp'], date_default_timezone_get()))
                ];
            })
            ->toArray();
    }

    /**
     * Parse a settings.yml file and the content files it references.
     *
     * @param array $settingsFile
     * @param string $entityPath
     *
     * @return array
     */
    private function parse($settingsFile, $entityPath)
    {
        $parse = function () use ($settingsFile) {
            $parsedSettingsFile =  $this->settingsParser->parse($settingsFile['path']);
            return $this->contentParserManager->parseContentFromSettings($parsedSettingsFile);
        };

        if ($this->diagnostics === null) {
            return $parse();
        }

        return $this->diagnostics->during($entityPath, $parse);
    }

    /**
     * Filter other files from directory and get settings.yml file
     *
     * @param $files
     *
     * @return array
     */
    private function getSettingsFileFromFilesArray($files)
    {
        return collect($files)
            ->whereStrict('basename', 'settings.yml')
            ->first();
    }

}