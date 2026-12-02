<?php
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Builders\MediaFolderBuilder;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Output\SourceFile;

class MediaFolderBuilderTest extends TestCase
{

    #[Test]
    public function it_copies_content_media_folder_in_project_root_into_media_folder_in_build_folder()
    {
        $fileSystem = $this->createVirtualFilesystemForPagesPostsAndMedia();
        $this->app->getContainer()[Filesystem::class] = function() use($fileSystem){
            return $fileSystem;
        };

        $builder = new MediaFolderBuilder();
        $files = $builder->build($this->siteModel());

        $this->assertEquals([
            'media/archive.zip' => 'media/archive.zip',
            'media/document.docx' => 'media/document.docx',
            'media/document.pdf' => 'media/document.pdf',
            'media/video.mp4' => 'media/video.mp4',
        ], $this->sources($files));

    }

    #[Test]
    public function it_respects_if_no_media_folder_is_present_in_project_root()
    {
        $fileSystem = $this->createVirtualFilesystemForPagesAndPosts();
        $this->app->getContainer()[Filesystem::class] = function() use($fileSystem){
            return $fileSystem;
        };

        $builder = new MediaFolderBuilder();
        $this->assertSame([], $builder->build($this->siteModel()));
    }

    #[Test]
    public function it_copies_subfolders_of_media_recursively_keeping_their_paths()
    {
        $fileSystem = $this->createFilesystem([
            'config.yml' => 'site-domain: http://flatblog.dev',
            'media' => [
                'top.pdf' => 'top',
                'press' => [
                    'kit.zip' => 'kit',
                    '2026' => ['report.pdf' => 'report'],
                ],
            ],
        ]);

        $this->app->getContainer()[Filesystem::class] = function() use($fileSystem){
            return $fileSystem;
        };

        $files = (new MediaFolderBuilder())->build($this->siteModel());

        $this->assertEquals([
            'media/press/2026/report.pdf' => 'media/press/2026/report.pdf',
            'media/press/kit.zip' => 'media/press/kit.zip',
            'media/top.pdf' => 'media/top.pdf',
        ], $this->sources($files));
    }

    private function sources(array $files)
    {
        return array_map(function (SourceFile $file) {
            return $file->path();
        }, $files);
    }

}