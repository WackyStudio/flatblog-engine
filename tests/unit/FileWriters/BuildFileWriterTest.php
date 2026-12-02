<?php
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Exceptions\KeyMissingInFileArrayException;
use WackyStudio\Flatblog\FileWriters\BuildFileWriter;
use WackyStudio\Flatblog\Output\BuildOutput;
use WackyStudio\Flatblog\Output\SourceFile;
use PHPUnit\Framework\Attributes\Test;

class BuildFileWriterTest extends TestCase
{

    private function publish(Filesystem $fileSystem, array $pages, array $files = [], $clean = false)
    {
        $output = new BuildOutput();
        $output->putPages($pages);
        $output->putFiles($files);

        return (new BuildFileWriter($fileSystem))->publish($output, $clean);
    }

    #[Test]
    public function it_writes_contents_into_single_file_and_puts_it_into_directory_structure_to_match_given_url()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();

        $this->publish($fileSystem, ['about' => '<h1>test</h1>']);

        $this->assertEquals('<h1>test</h1>', $fileSystem->read('build/about/index.html'));
    }

    #[Test]
    public function it_writes_contents_of_each_entity_in_array_of_multiple_files_and_puts_each_into_directory_structure_matching_its_url()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();

        $this->publish($fileSystem, [
            'blog/frontend/sass-rocks' => '<h1>Sass</h1>',
            'blog/frontend/vue-rocks-more' => '<h1>Vue</h1>',
            'blog/backend/publier-rocks-the-most' => '<h1>Publier</h1>',
        ]);

        $this->assertEquals('<h1>Sass</h1>', $fileSystem->read('build/blog/frontend/sass-rocks/index.html'));
        $this->assertEquals('<h1>Vue</h1>', $fileSystem->read('build/blog/frontend/vue-rocks-more/index.html'));
        $this->assertEquals('<h1>Publier</h1>', $fileSystem->read('build/blog/backend/publier-rocks-the-most/index.html'));
    }

    #[Test]
    public function it_throws_exception_if_no_url_is_given_as_key_in_array_for_multiple_files()
    {
        $this->expectException(KeyMissingInFileArrayException::class);
        $this->expectExceptionMessage('No key in form of URL path, was given in array');

        (new BuildOutput())->putPages(['<h1>Sass</h1>', '<h1>Vue</h1>']);
    }

    #[Test]
    public function it_supports_writing_pages_at_root_like_frontpages()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();

        $this->publish($fileSystem, ['_frontpage' => '<h1>Frontpage</h1>']);

        $this->assertEquals('<h1>Frontpage</h1>', $fileSystem->read('build/index.html'));
    }

    #[Test]
    public function it_copies_source_files_and_records_their_hash()
    {
        $fileSystem = $this->createFilesystem(['media' => ['a.pdf' => 'pdf bytes']]);

        $this->publish($fileSystem, [], ['media/a.pdf' => new SourceFile('media/a.pdf')]);

        $this->assertSame('pdf bytes', $fileSystem->read('build/media/a.pdf'));
        $manifest = json_decode($fileSystem->read(BuildFileWriter::MANIFEST), true);
        $this->assertSame(['version' => 2, 'hash' => 'xxh128', 'files' => ['media/a.pdf' => hash('xxh128', 'pdf bytes')]], array_diff_key($manifest, ['stat' => true]));
        $this->assertSame([], $manifest['stat'], 'Written this second: no stat recorded yet');
    }

    #[Test]
    public function a_version_1_sha256_manifest_still_decides_what_to_delete()
    {
        $fileSystem = $this->createFilesystem(['build' => ['old.html' => 'old', 'edited.html' => 'edited by hand']]);
        $fileSystem->write(BuildFileWriter::MANIFEST, json_encode(['version' => 1, 'files' => [
            'old.html' => hash('sha256', 'old'),
            'edited.html' => hash('sha256', 'as written'),
        ]]));

        $plan = $this->publish($fileSystem, ['new' => 'new']);

        $this->assertSame(['old.html'], $plan['delete'], 'Owned and untouched: deleted. Changed since: kept.');
        $this->assertFalse($fileSystem->has('build/old.html'));
        $this->assertTrue($fileSystem->has('build/edited.html'));
        $manifest = json_decode($fileSystem->read(BuildFileWriter::MANIFEST), true);
        $this->assertSame(['version' => 2, 'hash' => 'xxh128', 'files' => ['new/index.html' => hash('xxh128', 'new')]], array_diff_key($manifest, ['stat' => true]));
    }

    #[Test]
    public function a_manifest_with_an_unknown_hash_deletes_nothing()
    {
        $fileSystem = $this->createFilesystem(['build' => ['old.html' => 'old']]);
        $fileSystem->write(BuildFileWriter::MANIFEST, json_encode(['version' => 3, 'hash' => 'md5', 'files' => ['old.html' => hash('md5', 'old')]]));

        $plan = $this->publish($fileSystem, ['new' => 'new']);

        $this->assertSame([], $plan['delete']);
        $this->assertTrue($fileSystem->has('build/old.html'));
    }

    #[Test]
    public function plan_changes_nothing()
    {
        $fileSystem = $this->createFilesystem(['build' => ['old.html' => 'old', 'same/index.html' => 'same']]);
        $fileSystem->write(BuildFileWriter::MANIFEST, json_encode(['version' => 1, 'files' => ['old.html' => hash('sha256', 'old')]]));
        $output = new BuildOutput();
        $output->putPages(['same' => 'same', 'new' => 'new']);

        $plan = (new BuildFileWriter($fileSystem))->plan($output);

        $this->assertSame(['new/index.html'], $plan['write']);
        $this->assertSame(['same/index.html'], $plan['unchanged']);
        $this->assertSame(['old.html'], $plan['delete']);
        $this->assertTrue($fileSystem->has('build/old.html'));
        $this->assertFalse($fileSystem->has('build/new/index.html'));
    }

    #[Test]
    public function clean_uses_the_old_extension_rule_but_never_deletes_what_is_produced()
    {
        $fileSystem = $this->createFilesystem(['build' => [
            'test.txt' => 'lorem ipsum',
            'about/index.html' => '<h1>test</h1>',
            'app.js' => 'js',
            'site.css' => 'css',
            'logo.svg' => 'svg',
            'font.woff' => 'woff',
            'site.webmanifest' => '{}',
            'CNAME' => 'example.com',
        ]]);

        $plan = $this->publish($fileSystem, ['about' => '<h1>test</h1>'], [], true);

        $this->assertEqualsCanonicalizing(['test.txt', 'CNAME'], $plan['delete']);
        $this->assertSame(['about/index.html'], $plan['unchanged']);
        $this->assertFalse($fileSystem->has('build/test.txt'));
        $this->assertFalse($fileSystem->has('build/CNAME'));
        foreach (['about/index.html', 'app.js', 'site.css', 'logo.svg', 'font.woff', 'site.webmanifest'] as $kept) {
            $this->assertTrue($fileSystem->has("build/{$kept}"), $kept);
        }
    }

}
