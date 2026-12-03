<?php
namespace WackyStudio\Flatblog\Settings;

use Illuminate\Support\Collection;
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Exceptions\DirectoryReferenceInSettingsNotFoundException;
use WackyStudio\Flatblog\Exceptions\FileReferencedInSettingsNotFoundException;
use WackyStudio\Flatblog\File;
use WackyStudio\Flatblog\Parsers\ParserManager;
use WackyStudio\Flatblog\Filesystem\Listing;

class SettingsReferencesHandler
{

    /**
     * @var Filesystem
     */
    private $filesystem;


    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    public function handleFileReferences($settingsContent, $settingsFilePath)
    {
        $listing = null;

        return $this->resolveFileReferences($settingsContent, $settingsFilePath, $listing);
    }

    /**
     * @param Collection|null $listing The entity folder's deep listing, read on the
     *                                 first reference and reused for the others.
     */
    private function resolveFileReferences($settingsContent, $settingsFilePath, &$listing)
    {
        return collect($settingsContent)->transform(function ($setting, $key) use($settingsFilePath, $settingsContent, &$listing){

            if($setting === null){
                $setting = '';
            }

            if(!is_array($setting) && !is_object($setting) && str_contains($setting, 'file:'))
            {
                // Spaces around the path are not part of it: `file: x` means `file:x`.
                $fileBasename = trim(explode('file:', $setting)[1]);

                if ($listing === null) {
                    $listing = collect(Listing::contents($this->filesystem, $settingsFilePath, true));
                }

                // The file at exactly <entity folder>/<reference> wins.
                $file = $listing->first(function($file) use($fileBasename, $settingsFilePath){
                    return $file['type'] === 'file' && $file['path'] === ltrim($settingsFilePath, '/') . '/' . $fileBasename;
                });

                // Otherwise, as before Wave 6: the first path in listing order that contains
                // the reference, which may be in a subfolder. Sites that build today keep building.
                if($file === null)
                {
                    $file = $listing->filter(function($file) use($fileBasename){
                        // Laravel's old str_contains() never matched an empty needle.
                        return $fileBasename !== '' && str_contains($file['path'], $fileBasename);
                    })->first();
                }

                if($file == null)
                {
                    throw new FileReferencedInSettingsNotFoundException("Could not find {$fileBasename} file referenced in settings for {$settingsFilePath}");
                }

                return new File($file['path'], $file['timestamp'], $file['size'], $file['dirname'], $file['basename'], $file['extension'], $file['filename']);
            }

            if(is_array($setting))
            {
                return $this->resolveFileReferences($setting, $settingsFilePath, $listing);
            }

            return $setting;
        })->toArray();
    }

    public function handleDirectoryReferences($settingsContent, $settingsFilePath)
    {
        return collect($settingsContent)->transform(function ($setting) use($settingsFilePath){

            if(!is_array($setting) && !is_object($setting) && str_contains((string) $setting, 'dir:'))
            {
                $dirBasename = trim(explode('dir:', $setting)[1]);

                $files = collect(Listing::contents($this->filesystem, $settingsFilePath."/{$dirBasename}"))->filter(function($item){
                    return $item['type'] == 'file';
                })->flatMap(function ($item) {
                    return [$item['filename'] => new File($item['path'], $item['timestamp'], $item['size'], $item['dirname'], $item['basename'], $item['extension'],
                        $item['filename'])];
                })->toArray();

                if(count($files) == 0)
                {
                    throw new DirectoryReferenceInSettingsNotFoundException("Could not find {$dirBasename} directory referenced in settings for {$settingsFilePath}");
                }

                return $files;
            }

            if(is_array($setting))
            {
                return $this->handleDirectoryReferences($setting, $settingsFilePath);
            }

            return $setting;
        })->toArray();
    }

}