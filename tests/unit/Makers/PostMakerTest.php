<?php

use Carbon\CarbonImmutable;
use WackyStudio\Flatblog\Exceptions\CannotFindPostsException;
use WackyStudio\Flatblog\Makers\PostMaker;
use PHPUnit\Framework\Attributes\Test;

class PostMakerTest extends TestCase
{

    protected function setUp(): void
    {
        parent::setUp();
    }
    
    protected function tearDown(): void
    {
        parent::tearDown();
    }
    
    #[Test]
    public function it_takes_a_post_name_as_a_string_and_creates_a_new_post_with_correct_path_settings_file_and_content_file()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $maker = new PostMaker($fileSystem);
        $expectedDate = CarbonImmutable::now()->format('Y-m-d');
        $expectedSettingsFile = implode(PHP_EOL, [
            "title: 'Test Post'",
            "summary: 'Create your post summary here...'",
            "image: 'Give a path to your post image here, like images/image.jpg'",
            "content: 'file:content.md'",
            "date: '{$expectedDate}'",
            "thumbnail: 'Give a path to your thumbnail here, like images/thumbnail.jpg'",
            "alt: 'Describe the post image here...'",
            'featured_post: false',
            "seo_title: 'Test Post'",
            "seo_description: 'Create your SEO description here...'",
            "seo_keywords: 'Add comma separated keywords here...'",
            "fb_url: 'Give the URL to share on Facebook here...'",
            "header_image: 'Give a path to your header image here, like images/header.jpg'",
            ''
        ]);

        $name = 'Test Post';
        $maker->makeNewPostNamed($name);

        $this->assertTrue($fileSystem->has('posts/test-post/settings.yml'));
        $this->assertTrue($fileSystem->has('posts/test-post/content.md'));
        $this->assertEquals($expectedSettingsFile, $fileSystem->read('posts/test-post/settings.yml'));
    }
    
    #[Test]
    public function it_takes_a_post_name_and_a_category_and_creates_a_new_post_with_correct_path_settings_file_and_content_file()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $maker = new PostMaker($fileSystem);
        $expectedDate = CarbonImmutable::now()->format('Y-m-d');
        $expectedSettingsFile = implode(PHP_EOL, [
            "title: 'Test Post'",
            "summary: 'Create your post summary here...'",
            "image: 'Give a path to your post image here, like images/image.jpg'",
            "content: 'file:content.md'",
            "date: '{$expectedDate}'",
            "thumbnail: 'Give a path to your thumbnail here, like images/thumbnail.jpg'",
            "alt: 'Describe the post image here...'",
            'featured_post: false',
            "seo_title: 'Test Post'",
            "seo_description: 'Create your SEO description here...'",
            "seo_keywords: 'Add comma separated keywords here...'",
            "fb_url: 'Give the URL to share on Facebook here...'",
            "header_image: 'Give a path to your header image here, like images/header.jpg'",
            ''
        ]);

        $name = 'Test Post';
        $category = 'Test Category';
        $maker->makeNewPostNamed($name, $category);

        $this->assertTrue($fileSystem->has('posts/test-category/test-post/settings.yml'));
        $this->assertTrue($fileSystem->has('posts/test-category/test-post/content.md'));
        $this->assertEquals($expectedSettingsFile, $fileSystem->read('posts/test-category/test-post/settings.yml'));
    }

    #[Test]
    public function it_throws_exception_when_posts_directory_is_not_found()
    {
        $fileSystem = $this->createVirtualFilesystemForPages([
            'empty' => []
        ]);

        $maker = new PostMaker($fileSystem);

        $name = 'This should fail';
        try{
            $maker->makeNewPostNamed($name);
        }catch (CannotFindPostsException $e)
        {
            $this->assertEquals('Cannot find posts folder in current location', $e->getMessage());
            return;
        }

        $this->fail('Did not throw exception, when post folder is not found');
    }



    #[Test]
    public function a_new_post_has_every_required_key_and_builds_as_it_is()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $this->app->getContainer()[\League\Flysystem\Filesystem::class] = function () use ($fileSystem) {
            return $fileSystem;
        };

        (new PostMaker($fileSystem))->makeNewPostNamed('Brand New', 'Fresh Category');

        $raw = collect($this->app->getContainer()[\WackyStudio\Flatblog\Factories\RawEntityFactory::class]->getEntitiesForDirectory('posts'))
            ->first(function ($entity) {
                return $entity->getPath() === 'posts/fresh-category/brand-new';
            });
        $post = $this->app->getContainer()[\WackyStudio\Flatblog\Factories\PostEntityFactory::class]->make($raw);

        $this->assertSame('Brand New', $post->title);
        $this->assertSame('blog/fresh-category/brand-new', $post->destination());
        $this->assertSame('Post Contents', trim(strip_tags($post->content)));
    }
}
