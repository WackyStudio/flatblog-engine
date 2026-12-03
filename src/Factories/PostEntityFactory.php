<?php
namespace WackyStudio\Flatblog\Factories;

use Ausi\SlugGenerator\SlugGenerator;
use Ausi\SlugGenerator\SlugOptions;
use Carbon\CarbonImmutable;
use Cocur\Slugify\Slugify;
use Illuminate\Support\Arr;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Entities\PostEntity;
use WackyStudio\Flatblog\Entities\RawEntity;
use WackyStudio\Flatblog\Exceptions\InvalidDateGivenInSettingsFileException;
use WackyStudio\Flatblog\Exceptions\InvalidRelationArrayGivenInSettingsFileException;
use WackyStudio\Flatblog\Exceptions\PostIsMissingContentException;
use WackyStudio\Flatblog\Exceptions\PostIsMissingImageException;
use WackyStudio\Flatblog\Exceptions\PostIsMissingSummaryException;
use WackyStudio\Flatblog\Exceptions\PostIsMissingTitleException;

class PostEntityFactory
{
    /**
     * The keys every post's settings.yml must set (to anything but null), with
     * what is thrown when one is missing (each a PostIsMissingSettingException;
     * the post's settings file is appended to the message). `flatblog schema` and `flatblog check`
     * read this list, so it is the one place that defines a valid post.
     */
    const REQUIRED = [
        'title' => [PostIsMissingTitleException::class, 'Post is missing title'],
        'summary' => [PostIsMissingSummaryException::class, 'Post is missing summary'],
        'image' => [PostIsMissingImageException::class, 'Post is missing image'],
        'thumbnail' => [PostIsMissingImageException::class, 'Post is missing thumbnail'],
        'content' => [PostIsMissingContentException::class, 'Post is missing content'],
        'alt' => [PostIsMissingContentException::class, 'Post is missing alt'],
        'featured_post' => [PostIsMissingContentException::class, 'Post is missing featured post'],
        'seo_title' => [PostIsMissingContentException::class, 'Post is missing seo title'],
        'seo_description' => [PostIsMissingContentException::class, 'Post is missing seo description'],
        'seo_keywords' => [PostIsMissingContentException::class, 'Post is missing seo keywords'],
        'fb_url' => [PostIsMissingContentException::class, 'Post is missing facebook url'],
        'header_image' => [PostIsMissingContentException::class, 'Post is missing header image'],
    ];

    /**
     * @var Config
     */
    private $config;

    private $slugify;

    public function __construct(Config $config)
    {
        $this->config = $config;

        $this->slugify = new Slugify(['regexp' => '/([^a-z0-9\/]|-)+/']);
    }

    public function make(RawEntity $rawEntity)
    {
        $settings = $rawEntity->getSettings();

        // In this order: the first missing key is the one reported, with the post's settings file.
        foreach (self::REQUIRED as $key => [$exception, $message]) {
            if ( ! isset($settings[$key])) {
                throw new $exception("{$message}: {$rawEntity->getPath()}/settings.yml");
            }
        }

        return new PostEntity(
            $settings['title'],
            $this->handlePostDate($rawEntity, $settings),
            $category = mb_ucfirst($rawEntity->getSubDirectories()[1]),
            $this->handleCategoryLink($category),
            $settings['summary'],
            $settings['content'],
            $settings['image'],
            $this->handlePostDestination($this->slugify->slugify($rawEntity->getPath())),
            $settings['alt'],
            $settings['featured_post'],
            $settings['seo_title'],
            $settings['seo_description'],
            $settings['seo_keywords'],
            $settings['fb_url'],
            $settings['header_image'],
            $settings['thumbnail'],
            $this->handlePostRelations($rawEntity, $settings),
            Arr::last($rawEntity->getSubDirectories())
        );
    }

    /**
     * @param RawEntity $rawEntity
     * @param $settings
     *
     * @return mixed
     */
    protected function handlePostDate(RawEntity $rawEntity, $settings)
    {
        if ( ! isset($settings['date'])) {
            return $rawEntity->getDateTime();
        } else {
            try {
                // Plain DateTime parsing, as Chronos did: an unquoted YAML date
                // (parsed to an int timestamp) stays invalid.
                return CarbonImmutable::instance(new \DateTimeImmutable($settings['date']));
            } catch (\Exception $e) {
                throw new InvalidDateGivenInSettingsFileException("Invalid date given in settings file for {$rawEntity->getPath()}");
            }
        }
    }

    /**
     * The URL PostsBuilder writes the category page to: the posts prefix (`posts`
     * when unset) and the slugified category name.
     */
    private function handleCategoryLink($category)
    {
        $prefix = $this->config->get('posts.prefix') !== null ? $this->config->get('posts.prefix') : 'posts';

        return $prefix.'/'.$this->slugify->slugify($category);
    }

    /**
     * Kept as it was, because it decides output paths: `posts/` is removed anywhere
     * in the path, not only at the start, and strtolower() leaves non-ASCII letters
     * alone. The path is already slugified, so neither matters unless a folder
     * name inside it ends in `posts`. Anchoring it would move those pages.
     */
    private function handlePostDestination($path){

        $basePath = str_replace('posts/', '', strtolower($path));

        if($prefix =$this->config->get('posts.prefix'))
        {
            $basePath = "{$prefix}/{$basePath}";
        }

        return $basePath;
    }

    private function handlePostRelations(RawEntity $rawEntity, array $settings)
    {
        if ( ! isset($settings['related'])) {
            return [];
        }else{
            if(!is_array($settings['related'])){
                throw new InvalidRelationArrayGivenInSettingsFileException("Invalid relations array given in settings file for {$rawEntity->getPath()}");
            }

            return $settings['related'];
        }


    }
}