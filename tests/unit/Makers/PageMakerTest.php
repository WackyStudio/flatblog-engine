<?php
use WackyStudio\Flatblog\Exceptions\CannotFindPagesException;
use WackyStudio\Flatblog\Exceptions\ReferencedParentPageCannotBeFoundException;
use WackyStudio\Flatblog\Makers\PageMaker;
use PHPUnit\Framework\Attributes\Test;

class PageMakerTest extends TestCase
{
    #[Test]
    public function it_creates_a_new_page_with_given_name()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $pageMaker = new PageMaker($fileSystem);
        $expectedSettings = implode(PHP_EOL, [
            "template: 'the name of your template'",
            "title: 'Test Page'",
            "content: 'file:content.md'",
            ''
        ]);

        $pageMaker->makePageWithName('Test Page');

        $this->assertTrue($fileSystem->has('pages/test-page/settings.yml'));
        $this->assertEquals($expectedSettings, $fileSystem->read('pages/test-page/settings.yml'));
    }

    #[Test]
    public function it_creates_a_new_sub_page_to_a_parent_page_with_given_name()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $pageMaker = new PageMaker($fileSystem);
        $expectedSettings = implode(PHP_EOL, [
            "template: 'the name of your template'",
            "title: 'Test Page'",
            "content: 'file:content.md'",
            ''
        ]);

        $pageMaker->makePageWithName('Test Page', 'second-child');

        $this->assertTrue($fileSystem->has('pages/parent/child/second-child/test-page/settings.yml'));
        $this->assertEquals($expectedSettings, $fileSystem->read('pages/parent/child/second-child/test-page/settings.yml'));
    }

    #[Test]
    public function it_creates_a_new_page_with_a_given_name_and_template()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $pageMaker = new PageMaker($fileSystem);
        $expectedSettings = implode(PHP_EOL, [
            "template: test",
            "title: 'Test Page'",
            "content: 'file:content.md'",
            ''
        ]);

        $pageMaker->makePageWithName('Test Page', null, "test");

        $this->assertTrue($fileSystem->has('pages/test-page/settings.yml'));
        $this->assertEquals($expectedSettings, $fileSystem->read('pages/test-page/settings.yml'));
    }

    #[Test]
    public function it_creates_a_new_sub_page_with_given_name_and_template()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $pageMaker = new PageMaker($fileSystem);
        $expectedSettings = implode(PHP_EOL, [
            "template: test",
            "title: 'Test Page'",
            "content: 'file:content.md'",
            ''
        ]);

        $pageMaker->makePageWithName('Test Page', 'second-child', "test");

        $this->assertTrue($fileSystem->has('pages/parent/child/second-child/test-page/settings.yml'));
        $this->assertEquals($expectedSettings, $fileSystem->read('pages/parent/child/second-child/test-page/settings.yml'));
    }

    #[Test]
    public function it_throws_exception_if_pages_directory_cannot_be_found()
    {
        $fileSystem = $this->createVirtualFilesystemForPosts();
        $pageMaker = new PageMaker($fileSystem);

        try{
            $pageMaker->makePageWithName('Test Page');
        }catch (CannotFindPagesException $e)
        {
            $this->assertEquals('Cannot find pages folder in current location', $e->getMessage());
            return;
        }

        $this->fail('Did not throw exception for missing pages folder');
    }

    #[Test]
    public function it_throws_exception_if_parent_page_cannot_be_found()
    {
        $fileSystem = $this->createVirtualFilesystemForPages();
        $pageMaker = new PageMaker($fileSystem);

        try{
            $pageMaker->makePageWithName('Test Page', 'this-parent-should-not-exist');
        }catch (ReferencedParentPageCannotBeFoundException $e)
        {
            $this->assertEquals('Cannot find referenced parent page with name of: this-parent-should-not-exist', $e->getMessage());
            return;
        }

       $this->fail('Did not throw exception when referenced parent page, is not found');
    }

    #[Test]
    public function a_parent_is_a_page_folder_not_an_images_folder_or_a_file()
    {
        $fileSystem = $this->createFilesystem(['pages' => [
            'about' => [
                'settings.yml' => 'template: page',
                'images' => ['team.jpg' => 'jpg'],
                'content.md' => 'about',
            ],
            'legal' => ['privacy' => ['settings.yml' => 'template: page']],
            'zz' => ['images' => ['logo.png' => 'png']],
        ]]);
        $pageMaker = new PageMaker($fileSystem);

        // Before, pages/zz/images (the last images/ folder) was taken as the parent.
        $this->assertSame('Cannot find referenced parent page with name of: images', $this->pathOrMessage($pageMaker, 'Team', 'images'));
        $this->assertSame('pages/about/team', $pageMaker->pathFor('Team', 'about'));
        // A folder that only groups pages is a parent.
        $this->assertSame('pages/legal/terms', $pageMaker->pathFor('Terms', 'legal'));
        $this->assertSame('Cannot find referenced parent page with name of: content.md', $this->pathOrMessage($pageMaker, 'X', 'content.md'));
    }

    private function pathOrMessage(PageMaker $pageMaker, $name, $parent)
    {
        try {
            return $pageMaker->pathFor($name, $parent);
        } catch (ReferencedParentPageCannotBeFoundException $e) {
            return $e->getMessage();
        }
    }
}
