<?php
namespace WackyStudio\Flatblog\Makers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use League\Flysystem\Filesystem;
use League\Flysystem\UnableToWriteFile;
use Symfony\Component\Yaml\Yaml;
use WackyStudio\Flatblog\Exceptions\CannotFindPostsException;

class PostMaker
{

    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    public function makeNewPostNamed($name, $category = null)
    {
        if(!$this->filesystem->has('posts'))
        {
            throw new CannotFindPostsException('Cannot find posts folder in current location');
        }

        $path = collect(['posts']);

        if(!is_null($category))
        {
           $path->push(Str::slug($category));
        }

        $path->push(Str::slug($name));
        $path = $path->implode('/');

        // Every key PostEntityFactory requires, so the new post builds as it is.
        $this->writeNewFile($path . '/settings.yml', Yaml::dump([
            'title' => $name,
            'summary' => 'Create your post summary here...',
            'image' => 'Give a path to your post image here, like images/image.jpg',
            'content' => 'file:content.md',
            'date' => CarbonImmutable::now()->format('Y-m-d'),
            'thumbnail' => 'Give a path to your thumbnail here, like images/thumbnail.jpg',
            'alt' => 'Describe the post image here...',
            'featured_post' => false,
            'seo_title' => $name,
            'seo_description' => 'Create your SEO description here...',
            'seo_keywords' => 'Add comma separated keywords here...',
            'fb_url' => 'Give the URL to share on Facebook here...',
            'header_image' => 'Give a path to your header image here, like images/header.jpg',
        ]));

        $this->writeNewFile($path . '/content.md', 'Post Contents');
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
