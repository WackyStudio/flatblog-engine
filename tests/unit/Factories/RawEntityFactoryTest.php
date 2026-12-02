<?php
use Carbon\Carbon;
use WackyStudio\Flatblog\Entities\RawEntity;
use WackyStudio\Flatblog\File;
use WackyStudio\Flatblog\Factories\RawEntityFactory;
use WackyStudio\Flatblog\Parsers\ContentParserManager;
use WackyStudio\Flatblog\Tests\Doubles\FakeParser;
use WackyStudio\Flatblog\Settings\SettingsImportsHandler;
use WackyStudio\Flatblog\Settings\SettingsParser;
use WackyStudio\Flatblog\Settings\SettingsReferencesHandler;
use PHPUnit\Framework\Attributes\Test;

class RawEntityFactoryTest extends TestCase
{

    private $fileSystem;

    protected function setUp(): void
    {
        parent::setUp();
    }
    
    protected function tearDown(): void
    {
        parent::tearDown();
    }

    #[Test]
    public function it_creates_an_array_of_raw_entities_with_parsed_settings_and_content_for_directory()
    {
        $this->fileSystem = $this->createVirtualFilesystemForPosts();

        $settingsParser = Mockery::mock(SettingsParser::class)->shouldReceive('parse')->andReturn(['title'=>'test'])->getMock();
        $contentParser = Mockery::mock(ContentParserManager::class)->shouldReceive('parseContentFromSettings')->andReturn(['title'=>'test'])->getMock();
        $fileHandler = new RawEntityFactory($this->fileSystem, $settingsParser, $contentParser);

        $rawEntities = $fileHandler->getEntitiesForDirectory('posts');

        $this->assertEquals(4, count($rawEntities));
        $this->assertInstanceOf(RawEntity::class, $rawEntities[0]);
        $this->assertEquals('posts/Front end/sass-tricks-you-should-know', $rawEntities[3]->getPath());
        $this->assertArrayHasKey('title', $rawEntities[0]->getSettings());
    }

    #[Test]
    public function it_walks_through_directories_recursive_to_find_settings_file_an_therefore_a_raw_entity()
    {
        $this->fileSystem = $this->createVirtualFilesystemForPages();
        $settingsParser = new SettingsParser($this->fileSystem, new SettingsReferencesHandler($this->fileSystem), new SettingsImportsHandler($this->fileSystem));

        $contentParsers = [
            'md' => [
                FakeParser::class,
            ]
        ];

        $this->app->getContainer()[FakeParser::class] = function(){
            return new FakeParser();
        };

        $contentParser = new ContentParserManager($contentParsers, $this->fileSystem, $this->app->getContainer());

        $fileHandler = new RawEntityFactory($this->fileSystem, $settingsParser, $contentParser);

        $rawFileEntities = $fileHandler->getEntitiesForDirectory('pages');

        $this->assertEquals(4, count($rawFileEntities));
        $this->assertInstanceOf(RawEntity::class, $rawFileEntities[0]);
        $this->assertEquals('pages/about', $rawFileEntities[0]->getPath());
        $this->assertArrayHasKey('header', $rawFileEntities[0]->getSettings());
    }
}