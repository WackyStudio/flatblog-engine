<?php

namespace WackyStudio\Flatblog\Settings;

use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Exceptions\ImportedFileInSettingsFileNotFound;
use WackyStudio\Flatblog\Exceptions\SettingsFileNotFoundException;

class SettingsImportsHandler
{

    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {

        $this->filesystem = $filesystem;
    }

    public function handleImports($settingsFilePath)
    {
        if(!$this->filesystem->has($settingsFilePath)){
            throw new SettingsFileNotFoundException;
        }

        $folderPath = str_replace('settings.yml', '', $settingsFilePath);

        $contents = $this->filesystem->read($settingsFilePath);


        // The pattern Flux built: find('@import(')->anything()->then(')')->ignoreCase()->oneLine()
        $pattern = '/(@import\()(.*)(\))/i';

        $result = preg_replace_callback($pattern, function($item) use($folderPath){

            if(!$this->filesystem->has($folderPath . $item[2])){
                throw new ImportedFileInSettingsFileNotFound($folderPath . $item[2]);
            }

            return $this->filesystem->read($folderPath . $item[2]);
        }, $contents);

        return $result;
    }
}