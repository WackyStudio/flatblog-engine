<?php
namespace WackyStudio\Flatblog\Makers;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use League\Flysystem\Filesystem;
use League\Flysystem\UnableToWriteFile;
use Symfony\Component\Yaml\Yaml;
use WackyStudio\Flatblog\Exceptions\CannotFindPagesException;
use WackyStudio\Flatblog\Exceptions\ReferencedParentPageCannotBeFoundException;
use WackyStudio\Flatblog\Filesystem\Listing;

class PageMaker
{

    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Write pages/[<parent path>/]<slug>/settings.yml (template, title and
     * `content: file:content.md`) and its content.md.
     *
     * @return string The new page folder, site-relative.
     */
    public function makePageWithName($name, $parentPage = null, $template = null, $title = null)
    {
        $path = $this->pathFor($name, $parentPage);
        $title = $title ?? $name;

        $this->writeNewFile($path . '/settings.yml', Yaml::dump([
            'template' => (!is_null($template)) ? $template : 'the name of your template',
            'title' => $title,
            'content' => 'file:content.md',
        ]));
        $this->writeNewFile($path . '/content.md', "Write the content of {$title} here.\n");

        return $path;
    }

    /**
     * The folder makePageWithName() writes to.
     */
    public function pathFor($name, $parentPage = null): string
    {
        if(!$this->filesystem->has('pages'))
        {
            throw new CannotFindPagesException('Cannot find pages folder in current location');
        }

        $path = (!is_null($parentPage)) ? $this->getPathToParentPage($parentPage) : collect(['pages']);

        $path->push(Str::slug($name));

        return $path->implode('/');
    }

    /**
     * @param $parentPage
     *
     * @return Collection
     */
    protected function getPathToParentPage($parentPage)
    {
        $listing = collect(Listing::contents($this->filesystem, 'pages', true));
        $settingsFiles = $listing->filter(function ($item) {
            return $item['type'] === 'file' && $item['basename'] === 'settings.yml';
        })->pluck('path');

        // A parent is a folder with a page at or below it, so not a file or an
        // images/ folder. When several match, the last one wins, as with Laravel 5.2's flatten(1).
        $match = $listing
            ->filter(function ($item) use ($parentPage, $settingsFiles) {
                return $item['type'] === 'dir' && $item['basename'] == $parentPage
                    && $settingsFiles->contains(function ($path) use ($item) {
                        return str_starts_with($path, $item['path'] . '/');
                    });
            })
            ->last();

        if($match === null)
        {
            throw new ReferencedParentPageCannotBeFoundException("Cannot find referenced parent page with name of: {$parentPage}");
        }

        return collect([$match['path']]);
    }

    /**
     * Flysystem 1's write() refused to overwrite; Flysystem 3's doesn't.
     */
    private function writeNewFile($path, $contents)
    {
        if($this->filesystem->fileExists($path))
        {
            throw UnableToWriteFile::atLocation($path, 'File already exists');
        }

        $this->filesystem->write($path, $contents);
    }
}
