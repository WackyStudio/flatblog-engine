<?php

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Factories\PostEntityFactory;
use WackyStudio\Flatblog\Factories\RawEntityFactory;

/**
 * A post without `date:` is dated from its settings.yml mtime. Chronos built
 * that date in PHP's default timezone; Carbon 3's createFromTimestamp()
 * defaults to UTC. The golden master pins UTC, so only this test sees it.
 */
class PostDateTimezoneTest extends TestCase
{
    private $defaultTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->defaultTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Copenhagen');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimezone);
        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function an_mtime_just_before_midnight_utc_is_dated_the_next_day_in_the_default_timezone()
    {
        // 2021-03-01 23:30 UTC is 2021-03-02 00:30 in Copenhagen (CET, +01:00).
        $mtime = gmmktime(23, 30, 0, 3, 1, 2021);

        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $filesystem->write('posts/news/late-post/settings.yml', implode(PHP_EOL, [
            'title: Late post',
            'summary: Summary',
            'image: /image.jpg',
            'thumbnail: /thumb.jpg',
            'content: file:content.md',
            'alt: Alt',
            'featured_post: false',
            'seo_title: SEO',
            'seo_description: SEO description',
            'seo_keywords: keywords',
            'fb_url: /late-post',
            'header_image: /header.jpg',
        ]), ['timestamp' => $mtime]);
        $filesystem->write('posts/news/late-post/content.md', '# Late', ['timestamp' => $mtime]);

        $this->app->getContainer()[Filesystem::class] = function () use ($filesystem) {
            return $filesystem;
        };

        $rawEntities = $this->app->getContainer()[RawEntityFactory::class]->getEntitiesForDirectory('posts');
        $this->assertCount(1, $rawEntities);

        $config = Mockery::mock(Config::class);
        $config->shouldReceive('get')->with('posts.prefix')->andReturn('blog');
        $post = (new PostEntityFactory($config))->make($rawEntities[0]);

        $this->assertSame('2021-03-02 00:30:00 CET', $post->date->format('Y-m-d H:i:s T'));
        $this->assertSame('2021-03-02', $post->date->toDateString());
        $this->assertSame('Europe/Copenhagen', $post->date->getTimezone()->getName());
    }

    #[Test]
    public function file_references_get_their_timestamp_in_the_default_timezone()
    {
        $mtime = gmmktime(23, 30, 0, 3, 1, 2021);

        $file = new WackyStudio\Flatblog\File('posts/a/b.md', $mtime, 1, 'posts/a', 'b.md', 'md', 'b');

        $this->assertSame('2021-03-02 00:30:00 CET', $file->getTimestamp()->format('Y-m-d H:i:s T'));
    }
}
