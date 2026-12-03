<?php

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Images\VariantCache;

class VariantCacheTest extends PHPUnit\Framework\TestCase
{
    #[Test]
    public function entries_live_in_temp_images_under_a_two_character_folder()
    {
        $cache = new VariantCache(new Filesystem(new InMemoryFilesystemAdapter()));

        $this->assertSame('temp/images/ab/abcdef.webp', $cache->path('abcdef', 'webp'));
    }

    #[Test]
    public function prune_deletes_what_the_previous_build_used_and_this_one_did_not()
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $cache = new VariantCache($filesystem);

        foreach (['temp/images/aa/a.webp', 'temp/images/bb/b.webp', 'temp/images/cc/c.webp'] as $path) {
            $cache->put($path, 'x');
        }

        $this->assertSame([], $cache->prune(['temp/images/aa/a.webp', 'temp/images/bb/b.webp']), 'No index yet: nothing is deleted');
        $this->assertTrue($filesystem->fileExists('temp/images/cc/c.webp'), 'Unknown entries are left alone');

        $this->assertSame(['temp/images/aa/a.webp'], $cache->prune(['temp/images/bb/b.webp']));
        $this->assertFalse($filesystem->fileExists('temp/images/aa/a.webp'));
        $this->assertSame("[\n    \"temp/images/bb/b.webp\"\n]\n", $filesystem->read(VariantCache::INDEX));
    }

    #[Test]
    public function prune_never_deletes_outside_the_cache()
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $filesystem->write('posts/a/images/hero.jpg', 'source');
        $filesystem->write('temp/images/../../posts/a/images/hero.jpg', 'source');
        $filesystem->write(VariantCache::INDEX, json_encode(['posts/a/images/hero.jpg', 'temp/images/../../posts/a/images/hero.jpg', 42]));

        $this->assertSame([], (new VariantCache($filesystem))->prune([]));
        $this->assertTrue($filesystem->fileExists('posts/a/images/hero.jpg'));
    }
}
