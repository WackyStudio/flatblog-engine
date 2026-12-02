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

    public function makePageWithName($name, $parentPage = null, $template = null)
    {
        if(!$this->filesystem->has('pages'))
        {
            throw new CannotFindPagesException('Cannot find pages folder in current location');
        }

        $path = (!is_null($parentPage)) ? $this->getPathToParentPage($parentPage) : collect(['pages']);

        $path->push(Str::slug($name));
        $path = $path->implode('/');

        $this->writeNewFile($path . '/settings.yml', Yaml::dump([
            'template' => (!is_null($template)) ? $template : 'the name of your template'
        ]));
    }

    /**
     * @param $parentPage
     *
     * @return Collection
     */
    protected function getPathToParentPage($parentPage)
    {
        // When several entries match, the last one wins, as with Laravel 5.2's flatten(1).
        $match = collect(Listing::contents($this->filesystem, 'pages', true))
            ->filter(function ($item) use ($parentPage) {
                return $item['basename'] == $parentPage;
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
