<?php
use WackyStudio\Flatblog\Exceptions\DirectoryReferenceInSettingsNotFoundException;
use WackyStudio\Flatblog\Exceptions\FileReferencedInSettingsNotFoundException;
use WackyStudio\Flatblog\File;
use WackyStudio\Flatblog\Parsers\ParserManager;
use WackyStudio\Flatblog\Settings\SettingsReferencesHandler;
use PHPUnit\Framework\Attributes\Test;

class SettingsReferencesHandlerTest extends TestCase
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
    public function it_goes_through_settings_array_to_find_references_to_files()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $settingsContent = [
            'content' => 'file:content.md'
        ];
        $settingsFilePath = '/posts/Front end/sass-tricks-you-should-know';
        $settingsRefHandler = new SettingsReferencesHandler($fileSystem);

        $settingsWithParsedFileReferences = $settingsRefHandler->handleFileReferences($settingsContent, $settingsFilePath);

        $this->assertInstanceOf(File::class, $settingsWithParsedFileReferences['content']);

    }

    #[Test]
    public function it_goes_through_settings_array_recursively_to_find_references_to_files()
    {
        $fileSystem = $this->createVirtualFilesystemForPages([
            'pages' => [
                'about' => [
                    'banner' => [
                        'header.md' => '## header',
                        'subheader.md' => '### subheader',
                        'otherField.md' => '#### something'
                    ]
                ]
            ]
        ]);
        $settingsContent = [
            'banner' => [
                'text' => [
                    'header' => 'file:banner/header.md',
                    'subHeader' => 'file:banner/subheader.md'
                ],
                'someOtherField' => 'file:banner/otherField.md'
            ]
        ];
        $settingsFilePath = '/pages/about';
        $settingsRefHandler = new SettingsReferencesHandler($fileSystem);

        $settingsWithParsedFileReferences = $settingsRefHandler->handleFileReferences($settingsContent, $settingsFilePath);

        $this->assertInstanceOf(File::class, $settingsWithParsedFileReferences['banner']['text']['header']);
        $this->assertInstanceOf(File::class, $settingsWithParsedFileReferences['banner']['text']['subHeader']);
        $this->assertInstanceOf(File::class, $settingsWithParsedFileReferences['banner']['someOtherField']);
    }

    #[Test]
    public function it_goes_through_settings_array_to_find_references_to_directories()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $settingsContent = [
            'header' => ' Test header',
            'sections' => ' dir:sections'
        ];
        $settingsFilePath = '/pages/about';
        $settingsRefHandler = new SettingsReferencesHandler($fileSystem);

        $settingsWithParsedDirReferences = $settingsRefHandler->handleDirectoryReferences($settingsContent, $settingsFilePath);

        $this->assertArrayHasKey('test1', $settingsWithParsedDirReferences['sections']);
        $this->assertArrayHasKey('test2', $settingsWithParsedDirReferences['sections']);
        $this->assertInstanceOf(File::class, $settingsWithParsedDirReferences['sections']['test1']);
        $this->assertInstanceOf(File::class, $settingsWithParsedDirReferences['sections']['test2']);
    }

    #[Test]
    public function it_goes_through_settings_array_recursively_to_find_references_to_directories()
    {
        $fileSystem = $this->createVirtualFilesystemForPages([
            'pages' => [
                'about' => [
                    'sections' => [
                        'banner' => [
                            'header.md' => '## header',
                            'subheader.md' => '### subheader',
                        ],
                        'section1' => [
                            'header.md' => '## header',
                            'column1.md' => 'something something dark side',
                            'column2.jpg' => 'image'
                        ]
                    ]
                ]
            ]
        ]);
        $settingsContent = [
            'sections' => [
                'banner' => 'dir:sections/banner',
                'section1' => 'dir:sections/section1'
            ]
        ];
        $settingsFilePath = '/pages/about';
        $settingsRefHandler = new SettingsReferencesHandler($fileSystem);

        $settingsWithParsedDirReferences = $settingsRefHandler->handleDirectoryReferences($settingsContent, $settingsFilePath);

        $this->assertArrayHasKey('header', $settingsWithParsedDirReferences['sections']['banner']);
        $this->assertArrayHasKey('subheader', $settingsWithParsedDirReferences['sections']['banner']);
        $this->assertArrayHasKey('header', $settingsWithParsedDirReferences['sections']['section1']);
        $this->assertArrayHasKey('column1', $settingsWithParsedDirReferences['sections']['section1']);
        $this->assertArrayHasKey('column2', $settingsWithParsedDirReferences['sections']['section1']);
        $this->assertInstanceOf(File::class, $settingsWithParsedDirReferences['sections']['banner']['header']);
        $this->assertInstanceOf(File::class, $settingsWithParsedDirReferences['sections']['banner']['subheader']);
        $this->assertInstanceOf(File::class, $settingsWithParsedDirReferences['sections']['section1']['header']);
        $this->assertInstanceOf(File::class, $settingsWithParsedDirReferences['sections']['section1']['column1']);
        $this->assertInstanceOf(File::class, $settingsWithParsedDirReferences['sections']['section1']['column2']);

    }
    
    #[Test]
    public function it_throws_exception_if_a_reference_to_a_file_cannot_be_found()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts([
        ]);
        $settingsContent = [
            'content' => 'file:shouldnotbefound.md'
        ];
        $settingsFilePath = '/posts/Frontend/sass-tricks-you-should-know';
        $settingsRefHandler = new SettingsReferencesHandler($fileSystem);

        try{
            $settingsWithParsedFileReferences = $settingsRefHandler->handleFileReferences($settingsContent, $settingsFilePath);
        }catch(FileReferencedInSettingsNotFoundException $e)
        {
            $this->assertEquals("Could not find shouldnotbefound.md file referenced in settings for /posts/Frontend/sass-tricks-you-should-know", $e->getMessage());
            return;
        }

        $this->fail('An exception for missing file, was not thrown');
    }
    
    #[Test]
    public function it_throws_exception_if_a_reference_to_a_directory_cannot_be_found()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $settingsContent = [
            'header' => ' Test header',
            'sections' => ' dir:shouldnotbefound'
        ];
        $settingsFilePath = '/pages/about';
        $settingsRefHandler = new SettingsReferencesHandler($fileSystem);

        try{
            $settingsWithParsedDirReferences = $settingsRefHandler->handleDirectoryReferences($settingsContent, $settingsFilePath);
        }catch (DirectoryReferenceInSettingsNotFoundException $e)
        {
            $this->assertEquals('Could not find shouldnotbefound directory referenced in settings for /pages/about', $e->getMessage());
            return;
        }

        $this->fail('An exception for missing directory, was not thrown');
    }

    #[Test]
    public function it_can_handle_a_null_reference_and_converts_this_to_an_empty_string()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $settingsContent = [
            'content' => null,
        ];
        $settingsFilePath = '/posts/Front end/sass-tricks-you-should-know';
        $settingsRefHandler = new SettingsReferencesHandler($fileSystem);

        $settingsWithParsedFileReferences = $settingsRefHandler->handleFileReferences($settingsContent, $settingsFilePath);

        $this->assertEmpty($settingsWithParsedFileReferences['content']);
    }



    #[Test]
    public function a_file_reference_resolves_to_the_exact_path_before_a_nested_or_partial_match()
    {
        $fileSystem = $this->createFilesystem(['pages' => ['about' => [
            'settings.yml' => 'template: page',
            'content.md' => 'own content',
            'intro.md' => 'own intro',
            'extra-intro.md' => 'sorts first, contains intro.md',
            'child' => ['settings.yml' => 'template: page', 'content.md' => 'child content'],
        ]]]);
        $handler = new SettingsReferencesHandler($fileSystem);

        $settings = $handler->handleFileReferences(['content' => 'file:content.md', 'intro' => 'file:intro.md'], 'pages/about');

        // Before Wave 6 both resolved to the first path containing the name:
        // pages/about/child/content.md and pages/about/extra-intro.md.
        $this->assertSame('pages/about/content.md', $settings['content']->getPath());
        $this->assertSame('pages/about/intro.md', $settings['intro']->getPath());
    }

    #[Test]
    public function a_file_reference_without_an_exact_match_still_finds_the_file_as_before()
    {
        $fileSystem = $this->createFilesystem(['posts' => ['news' => ['launch' => [
            'settings.yml' => 'title: t',
            'images' => ['hero.jpg' => 'jpg'],
        ]]]]);
        $handler = new SettingsReferencesHandler($fileSystem);

        $settings = $handler->handleFileReferences(['image' => 'file:hero.jpg'], 'posts/news/launch');

        $this->assertSame('posts/news/launch/images/hero.jpg', $settings['image']->getPath());
    }

    #[Test]
    public function spaces_around_a_reference_path_are_not_part_of_it()
    {
        $fileSystem = $this->createFilesystem(['pages' => ['about' => [
            'settings.yml' => 'template: page',
            'content.md' => 'own content',
            'gallery' => ['a.jpg' => 'jpg'],
        ]]]);
        $handler = new SettingsReferencesHandler($fileSystem);

        $files = $handler->handleFileReferences(['content' => 'file: content.md ', 'plain' => 'file:content.md'], 'pages/about');
        $dirs = $handler->handleDirectoryReferences(['gallery' => 'dir: gallery'], 'pages/about');

        $this->assertSame('pages/about/content.md', $files['content']->getPath());
        $this->assertSame('pages/about/content.md', $files['plain']->getPath());
        $this->assertSame(['a'], array_keys($dirs['gallery']));
    }
}
