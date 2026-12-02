<?php
use League\Flysystem\Filesystem;
use WackyStudio\Flatblog\Builders\ImageFolderBuilder;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Output\SourceFile;

class ImageFolderBuilderTest extends TestCase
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
    public function it_takes_all_images_found_in_files_for_raw_entities_and_moves_them_to_images_folder()
    {
        $fileSystem = $this->createVirtualFilesystemForPagesAndPosts();
        $this->app->getContainer()[Filesystem::class] = function() use($fileSystem){
            return $fileSystem;
        };
        $rawPageEntities = ($this->app->getContainer()[RawEntityFactory::class])->getEntitiesForDirectory('pages');
        $rawPostEntities = ($this->app->getContainer()[RawEntityFactory::class])->getEntitiesForDirectory('posts');

        $rawEntities = collect([])->merge($rawPageEntities)->merge($rawPostEntities)->toArray();


        $imageFolderBuilder = new ImageFolderBuilder($rawEntities, $fileSystem);

        $images = $imageFolderBuilder->build();

        $this->assertEquals([
            'images/aboutImage.jpg' => 'pages/about/images/aboutImage.jpg',
            'images/svgImage.svg' => 'pages/about/images/svgImage.svg',
            'images/webpImage.webp' => 'pages/about/images/webpImage.webp',
            'images/childImage.gif' => 'pages/parent/child/images/childImage.gif',
            'images/second-child-image.bmp' => 'pages/parent/child/second-child/images/second-child-image.bmp',
            'images/parentImage.png' => 'pages/parent/images/parentImage.png',
            'images/someimage-thumb.jpg' => 'posts/Backend/do-you-really-need-a-backend-for-that/images/someimage-thumb.jpg',
            'images/someimage.jpg' => 'posts/Backend/do-you-really-need-a-backend-for-that/images/someimage.jpg',
        ], array_map(function (SourceFile $file) {
            return $file->path();
        }, $images));
        $this->assertFalse($fileSystem->has('build'), 'Builders only stage; nothing is written');
    }

}