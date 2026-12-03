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
     * What a new post's image settings say until an image is added
     * (`flatblog add:images` replaces them).
     */
    const IMAGE_PLACEHOLDERS = [
        'image' => 'Give a path to your post image here, like images/image.jpg',
        'thumbnail' => 'Give a path to your thumbnail here, like images/thumbnail.jpg',
        'header_image' => 'Give a path to your header image here, like images/header.jpg',
    ];

    /**
     * @var Filesystem
     */
    private $filesystem;

    public function __construct(Filesystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Write posts/<category>/<slug>/settings.yml with every key a post requires
     * (PostEntityFactory::REQUIRED) and its content.md.
     *
     * The category is an existing category folder when one has the same name
     * or the same slug (so "News" goes into posts/News, not a new posts/news);
     * otherwise its slug.
     *
     * @param array $fields Values to use instead of the placeholders: title,
     *                      summary, date (Y-m-d), featured_post.
     *
     * @return string The new post folder, site-relative.
     */
    public function makeNewPostNamed($name, $category = null, array $fields = [])
    {
        $path = $this->pathFor($name, $category);
        $title = $fields['title'] ?? $name;

        // Every key PostEntityFactory requires, so the new post builds as it is.
        $this->writeNewFile($path . '/settings.yml', Yaml::dump([
            'title' => $title,
            'summary' => $fields['summary'] ?? 'Create your post summary here...',
            'image' => self::IMAGE_PLACEHOLDERS['image'],
            'content' => 'file:content.md',
            'date' => $fields['date'] ?? CarbonImmutable::now()->format('Y-m-d'),
            'thumbnail' => self::IMAGE_PLACEHOLDERS['thumbnail'],
            'alt' => 'Describe the post image here...',
            'featured_post' => (bool) ($fields['featured_post'] ?? false),
            'seo_title' => $title,
            'seo_description' => 'Create your SEO description here...',
            'seo_keywords' => 'Add comma separated keywords here...',
            'fb_url' => 'Give the URL to share on Facebook here...',
            'header_image' => self::IMAGE_PLACEHOLDERS['header_image'],
        ]));

        $this->writeNewFile($path . '/content.md', 'Post Contents');

        return $path;
    }

    /**
     * The folder makeNewPostNamed() writes to.
     */
    public function pathFor($name, $category = null): string
    {
        if(!$this->filesystem->has('posts'))
        {
            throw new CannotFindPostsException('Cannot find posts folder in current location');
        }

        $path = collect(['posts']);

        if(!is_null($category))
        {
           $path->push($this->categoryFolder($category));
        }

        $path->push(Str::slug($name));

        return $path->implode('/');
    }

    private function categoryFolder($category)
    {
        $slug = Str::slug($category);

        foreach ($this->filesystem->listContents('posts') as $item) {
            $folder = basename($item->path());

            if ($item->isDir() && ($folder === $category || Str::slug($folder) === $slug)) {
                return $folder;
            }
        }

        return $slug;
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
