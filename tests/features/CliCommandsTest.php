<?php

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\ApplicationTester;
use WackyStudio\Flatblog\Cli\ProcessRunner;
use WackyStudio\Flatblog\Core\ApplicationFactory;
use WackyStudio\Flatblog\Factories\PostEntityFactory;
use WackyStudio\Flatblog\Tests\Doubles\FakeProcessRunner;
use WackyStudio\Flatblog\Tests\Doubles\SiteCopy;

/**
 * The agent-ready commands (docs/cli.md) on copies of the fixture site, run
 * in-process through the real command registrations. Every JSON answer is one
 * line with v, command and ok.
 */
class CliCommandsTest extends PHPUnit\Framework\TestCase
{
    const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private $cwd;
    private $errorReporting;
    /** @var FakeProcessRunner */
    private $runner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cwd = getcwd();
        // A real run reports every PHP warning; PHPUnit lowers error_reporting.
        $this->errorReporting = error_reporting(E_ALL);
        $this->runner = new FakeProcessRunner();
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        error_reporting($this->errorReporting);
        parent::tearDown();
    }

    /**
     * @return array [exit code, stdout, stderr]
     */
    private function flatblog(string $site, array $input): array
    {
        chdir($site);
        $app = (new ApplicationFactory(require __DIR__ . '/../../src/dependencies.php'))->boot();
        require __DIR__ . '/../../src/commands.php';
        $app->setAutoExit(false);
        $runner = $this->runner;
        $app->getContainer()[ProcessRunner::class] = function () use ($runner) {
            return $runner;
        };

        $tester = new ApplicationTester($app);
        $exit = $tester->run($input, ['capture_stderr_separately' => true]);

        return [$exit, $tester->getDisplay(), $tester->getErrorOutput()];
    }

    /**
     * @return array [exit code, decoded JSON]
     */
    private function json(string $site, array $input): array
    {
        [$exit, $stdout] = $this->flatblog($site, $input + ['--json' => true]);
        $lines = explode("\n", rtrim($stdout, "\n"));
        $this->assertCount(1, $lines, "--json prints one line: {$stdout}");
        $document = json_decode($lines[0], true);
        $this->assertIsArray($document, $stdout);
        $this->assertSame(1, $document['v']);
        $this->assertSame($input['command'], $document['command']);
        $this->assertIsBool($document['ok']);

        return [$exit, $document];
    }

    private function codes(array $diagnostics): array
    {
        return array_map(fn ($d) => $d['code'] . ' ' . $d['location'], $diagnostics);
    }

    #[Test]
    public function check_on_the_fixture_is_clean_and_writes_nothing_to_build()
    {
        $site = SiteCopy::make('check-clean');
        $before = SiteCopy::hashes($site);

        [$exit, $answer] = $this->json($site, ['command' => 'check']);

        $this->assertSame(0, $exit);
        $this->assertSame(['v', 'command', 'ok', 'strict', 'errors', 'warnings', 'engine', 'staged', 'files', 'diagnostics'], array_keys($answer));
        $this->assertTrue($answer['ok']);
        $this->assertSame([0, 0, true, 39, []], [$answer['errors'], $answer['warnings'], $answer['staged'], $answer['files'], $answer['diagnostics']]);
        $this->assertSame($before, SiteCopy::hashes($site), 'check must not touch build/ or the sources');

        [$exit, $human] = $this->flatblog($site, ['command' => 'check']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('check: 0 errors, 0 warnings · a build would produce 39 files · build/ not touched', $human);
    }

    #[Test]
    public function check_reports_every_broken_entry_with_file_line_and_hint_and_does_not_stage()
    {
        $site = SiteCopy::make('check-broken');
        // A post without alt, an unquoted date and a related post that doesn't exist.
        $post = "{$site}/posts/News/launch-day/settings.yml";
        file_put_contents($post, str_replace(["alt: 'Image for Launch day'\n", "date: '2021-03-01'", '  - first-steps'], ['', 'date: 2021-03-01', '  - no-such-post'], file_get_contents($post)));
        // A page with a template that doesn't exist, one with a missing file: reference, one with broken YAML.
        file_put_contents("{$site}/pages/contact/settings.yml", "template: nope\ntitle: Contact\ncontent: file:contact.md\n");
        // The space after `file:` is not part of the path, and check still finds the line.
        file_put_contents("{$site}/pages/home/settings.yml", "template: frontpage\nheadline: Welcome\ncontent: 'file: missing.md'\n");
        file_put_contents("{$site}/pages/legal/privacy/settings.yml", "template: page\ntitle: [unclosed\n");

        [$exit, $answer] = $this->json($site, ['command' => 'check']);

        $this->assertSame(1, $exit);
        $this->assertFalse($answer['ok']);
        $this->assertFalse($answer['staged']);
        $this->assertNull($answer['files']);
        $codes = $this->codes($answer['diagnostics']);
        $this->assertContains('page.unknown-template pages/contact/settings.yml:1', $codes);
        $this->assertContains('settings.missing-file pages/home/settings.yml:3', $codes);
        $this->assertContains('post.missing-key posts/News/launch-day/settings.yml', $codes);
        $this->assertContains('post.schema posts/News/launch-day/settings.yml:6', $codes);
        $this->assertContains('post.unknown-related posts/News/launch-day/settings.yml:9', $codes);
        $this->assertCount(1, array_filter($codes, fn ($code) => str_starts_with($code, 'settings.yaml pages/legal/privacy/settings.yml')));

        foreach ($answer['diagnostics'] as $diagnostic) {
            $this->assertSame(['severity', 'code', 'message', 'file', 'line', 'location', 'hint', 'origin', 'count', 'pages'], array_keys($diagnostic));
            $this->assertNotSame('', $diagnostic['hint']);
            $this->assertStringStartsNotWith('/', $diagnostic['file']);
        }

        $missing = array_values(array_filter($answer['diagnostics'], fn ($d) => $d['code'] === 'post.missing-key'))[0];
        $this->assertSame('post has no alt.', $missing['message']);
        $this->assertStringContainsString('Views: categories.all, categories.single, frontpage, layouts.base', array_values(array_filter($answer['diagnostics'], fn ($d) => $d['code'] === 'page.unknown-template'))[0]['hint']);
    }

    #[Test]
    public function check_strict_also_fails_on_site_warnings()
    {
        $site = SiteCopy::make('check-strict');
        $post = "{$site}/posts/News/launch-day/settings.yml";
        file_put_contents($post, str_replace('  - first-steps', '  - gone', file_get_contents($post)));

        [$exit, $answer] = $this->json($site, ['command' => 'check']);
        $this->assertSame([0, true, 1], [$exit, $answer['ok'], $answer['warnings']]);
        $this->assertSame('post.unknown-related', $answer['diagnostics'][0]['code']);

        [$exit, $answer] = $this->json($site, ['command' => 'check', '--strict' => true]);
        $this->assertSame([1, false, true], [$exit, $answer['ok'], $answer['strict']]);
    }

    #[Test]
    public function check_outside_a_site_says_where_to_run_it()
    {
        $empty = __DIR__ . '/../temp/cli/empty';
        SiteCopy::remove($empty);
        mkdir($empty, 0777, true);

        [$exit, $answer] = $this->json(realpath($empty), ['command' => 'check']);

        $this->assertSame(1, $exit);
        $this->assertSame('config.missing', $answer['diagnostics'][0]['code']);
    }

    #[Test]
    public function list_gives_source_url_and_output_and_filters()
    {
        $site = SiteCopy::make('list');

        [$exit, $answer] = $this->json($site, ['command' => 'list']);
        $this->assertSame(0, $exit);
        $this->assertSame(['v', 'command', 'ok', 'pages', 'posts', 'categories'], array_keys($answer));
        $this->assertCount(5, $answer['pages']);
        $this->assertCount(8, $answer['posts']);
        $this->assertSame(['type' => 'page', 'source' => 'pages/home', 'url' => '/', 'output' => 'build/index.html', 'template' => 'frontpage', 'title' => null], $answer['pages'][3]);
        $post = array_values(array_filter($answer['posts'], fn ($p) => $p['source'] === 'posts/æbler og øl/høst'))[0];
        $this->assertSame(['/blog/aebler-og-oel/hoest/', 'build/blog/aebler-og-oel/hoest/index.html', 'Æbler og øl'], [$post['url'], $post['output'], $post['category']]);
        $this->assertSame(['News', 'Tutorials', 'Æbler og øl'], array_column($answer['categories'], 'name'));

        [, $pages] = $this->json($site, ['command' => 'list', '--pages' => true]);
        $this->assertSame([5, 0, 0], [count($pages['pages']), count($pages['posts']), count($pages['categories'])]);

        [, $news] = $this->json($site, ['command' => 'list', '--category' => 'news']);
        $this->assertSame([0, 3, ['News']], [count($news['pages']), count($news['posts']), array_column($news['categories'], 'name')]);

        [$exit, $unknown] = $this->json($site, ['command' => 'list', '--category' => 'Nope']);
        $this->assertSame([1, false, 'unknown-category'], [$exit, $unknown['ok'], $unknown['error']['code']]);
        $this->assertSame('Categories: News, Tutorials, Æbler og øl.', $unknown['error']['hint']);
    }

    #[Test]
    public function explain_names_the_outputs_a_source_affects()
    {
        $site = SiteCopy::make('explain');

        [$exit, $post] = $this->json($site, ['command' => 'explain', 'path' => 'posts/News/launch-day/content.md']);
        $this->assertSame(0, $exit);
        $this->assertSame(['v', 'command', 'ok', 'path', 'kind', 'entry', 'all', 'outputs', 'note'], array_keys($post));
        $this->assertSame('post', $post['kind']);
        $this->assertSame('posts/News/launch-day', $post['entry']['source']);
        $outputs = array_column($post['outputs'], 'output');
        $this->assertSame('build/blog/news/launch-day/index.html', $outputs[0]);
        $this->assertContains('build/blog/news/index.html', $outputs);
        $this->assertContains('build/blog/page/3/index.html', $outputs);
        $this->assertContains('build/blog/tutorials/first-steps/index.html', $outputs, 'first-steps relates to launch-day');
        $this->assertContains('build/sitemap.txt', $outputs);

        [, $view] = $this->json($site, ['command' => 'explain', 'path' => 'resources/views/partials/post-card.blade.php']);
        $this->assertSame('template', $view['kind']);
        $this->assertNotContains('build/about/index.html', array_column($view['outputs'], 'output'));
        $this->assertContains('build/blog/index.html', array_column($view['outputs'], 'output'));

        [, $image] = $this->json($site, ['command' => 'explain', 'path' => 'posts/News/launch-day/images/launch.png']);
        $this->assertSame(['image', ['build/images/launch.png'], ['posts/News/launch-day/settings.yml']], [$image['kind'], array_column($image['outputs'], 'output'), $image['referencedBy']]);

        [, $output] = $this->json($site, ['command' => 'explain', 'path' => "{$site}/build/about/index.html"]);
        $this->assertSame([['source' => 'pages/about', 'output' => 'build/about/index.html', 'template' => 'page']], $output['sources']);

        [, $config] = $this->json($site, ['command' => 'explain', 'path' => 'config.yml']);
        $this->assertTrue($config['all']);

        [, $other] = $this->json($site, ['command' => 'explain', 'path' => 'README.md']);
        $this->assertSame(['other', []], [$other['kind'], $other['outputs']]);

        [$exit, $escape] = $this->json($site, ['command' => 'explain', 'path' => '../../etc/passwd']);
        $this->assertSame([1, 'unsafe-path'], [$exit, $escape['error']['code']]);
    }

    #[Test]
    public function schema_prints_the_three_schemas_built_from_the_code()
    {
        $site = SiteCopy::make('schema');

        [$exit, $answer] = $this->json($site, ['command' => 'schema']);
        $this->assertSame(0, $exit);
        $this->assertSame(['config', 'page', 'post'], array_keys($answer['schemas']));
        $this->assertSame(array_keys(PostEntityFactory::REQUIRED), $answer['schemas']['post']['required']);

        [$exit, $raw] = $this->flatblog($site, ['command' => 'schema', 'name' => 'page']);
        $this->assertSame(0, $exit);
        $this->assertSame(['template'], json_decode($raw, true)['required']);

        [$exit, $unknown] = $this->json($site, ['command' => 'schema', 'name' => 'nope']);
        $this->assertSame([1, 'unknown-schema'], [$exit, $unknown['error']['code']]);
    }

    #[Test]
    public function create_post_writes_a_post_that_passes_check_and_ends_with_check_and_git_status()
    {
        $site = SiteCopy::make('create-post');
        $this->runner = new FakeProcessRunner(['?? posts/News/hello/']);

        [$exit, $answer] = $this->json($site, ['command' => 'create:post', 'category' => 'news', 'name' => 'Hello', '--title' => 'Hello there', '--date' => '2024-05-01', '--featured' => true]);

        $this->assertSame(0, $exit);
        $this->assertSame(['v', 'command', 'ok', 'dryRun', 'entry', 'changes', 'warnings', 'check', 'git'], array_keys($answer));
        $this->assertSame('posts/News/hello', $answer['entry']['source'], 'an existing category folder is matched by slug');
        $this->assertSame(['posts/News/hello/settings.yml', 'posts/News/hello/content.md'], array_column($answer['changes'], 'path'));
        $this->assertSame([0, 0, true, 40], [$answer['check']['errors'], $answer['check']['warnings'], $answer['check']['staged'], $answer['check']['files']]);
        $this->assertSame(['?? posts/News/hello/'], $answer['git']);
        $this->assertSame(['git', '-c', 'core.quotePath=false', 'status', '--short', '--', '.'], end($this->runner->commands)[0]);

        $settings = file_get_contents("{$site}/posts/News/hello/settings.yml");
        $this->assertStringContainsString("title: 'Hello there'\n", $settings);
        $this->assertStringContainsString("date: '2024-05-01'\n", $settings);
        $this->assertStringContainsString("featured_post: true\n", $settings);

        // The arguments as they always were still work.
        [$exit, $human] = $this->flatblog($site, ['command' => 'create:post', 'category' => 'Brand New', 'name' => 'First one']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Created Post: First one', $human);
        $this->assertFileExists("{$site}/posts/brand-new/first-one/settings.yml");

        [$exit, $again] = $this->json($site, ['command' => 'create:post', 'category' => 'News', 'name' => 'Hello']);
        $this->assertSame([1, 'exists'], [$exit, $again['error']['code']]);

        [$exit, $date] = $this->json($site, ['command' => 'create:post', 'category' => 'News', 'name' => 'Other', '--date' => '2024-13-01']);
        $this->assertSame([1, 'invalid-date'], [$exit, $date['error']['code']]);
        $this->assertDirectoryDoesNotExist("{$site}/posts/News/other");
    }

    #[Test]
    public function create_page_uses_a_template_that_exists()
    {
        $site = SiteCopy::make('create-page');

        [$exit, $answer] = $this->json($site, ['command' => 'create:page', 'name' => 'Prices']);
        $this->assertSame(0, $exit);
        $this->assertSame(['type' => 'page', 'source' => 'pages/prices', 'template' => 'page'], $answer['entry']);
        $this->assertSame("template: page\ntitle: Prices\ncontent: 'file:content.md'\n", file_get_contents("{$site}/pages/prices/settings.yml"));
        $this->assertSame(0, $answer['check']['errors']);
        $this->assertNull($answer['git'], 'not a git repository');

        [$exit, $child] = $this->json($site, ['command' => 'create:page', 'name' => 'Jobs', '--parent' => 'about', '--title' => 'Work with us']);
        $this->assertSame(0, $exit);
        $this->assertSame('pages/about/jobs', $child['entry']['source']);

        [$exit, $unknown] = $this->json($site, ['command' => 'create:page', 'name' => 'X', '--template' => 'nope']);
        $this->assertSame([1, 'unknown-template'], [$exit, $unknown['error']['code']]);
        $this->assertDirectoryDoesNotExist("{$site}/pages/x");
    }

    #[Test]
    public function check_list_and_delete_match_a_frontpage_written_with_capitals_like_the_build()
    {
        $site = SiteCopy::make('frontpage-case');
        file_put_contents("{$site}/config.yml", str_replace('frontpage: home', 'frontpage: Home', file_get_contents("{$site}/config.yml"), $replaced));
        $this->assertSame(1, $replaced);

        [, $check] = $this->json($site, ['command' => 'check']);
        $this->assertNotContains('config.unknown-frontpage', array_column($check['diagnostics'], 'code'));

        [, $list] = $this->json($site, ['command' => 'list']);
        $home = array_values(array_filter($list['pages'], fn ($p) => $p['source'] === 'pages/home'))[0];
        $this->assertSame(['/', 'build/index.html'], [$home['url'], $home['output']]);

        [, $delete] = $this->json($site, ['command' => 'delete', 'paths' => ['pages/home']]);
        $this->assertContains('pages/home is the front page (pages.frontpage in config.yml); without it the build has no build/index.html.', $delete['warnings']);
    }

    #[Test]
    public function delete_is_a_dry_run_without_yes_and_changes_nothing()
    {
        $site = SiteCopy::make('delete-dry');
        $before = SiteCopy::hashes($site);

        [$exit, $answer] = $this->json($site, ['command' => 'delete', 'paths' => ['posts/News/*', 'pages/home']]);

        $this->assertSame(0, $exit);
        $this->assertTrue($answer['dryRun']);
        $this->assertSame(['v', 'command', 'ok', 'dryRun', 'entries', 'changes', 'warnings', 'check', 'git'], array_keys($answer));
        $this->assertSame(['pages/home', 'posts/News/launch-day', 'posts/News/second-update', 'posts/News/year-in-review', 'posts/News'], array_column($answer['changes'], 'path'));
        $this->assertSame(7, $answer['changes'][1]['files']);
        $this->assertContains('posts/Tutorials/first-steps relates to launch-day; remove it from related: there, or its template gets null.', $answer['warnings']);
        $this->assertContains('pages/home is the front page (pages.frontpage in config.yml); without it the build has no build/index.html.', $answer['warnings']);
        $this->assertNull($answer['check']);
        $this->assertSame($before, SiteCopy::hashes($site));
        $this->assertSame([], $this->runner->commands, 'a dry run runs neither check nor git');
    }

    #[Test]
    public function delete_with_yes_removes_the_entries_nested_pages_and_empty_category_folders()
    {
        $site = SiteCopy::make('delete-yes');

        [$exit, $answer] = $this->json($site, ['command' => 'delete', 'paths' => ['pages/about', 'posts/æbler og øl/*'], '--yes' => true]);

        $this->assertSame(0, $exit);
        $this->assertFalse($answer['dryRun']);
        $this->assertSame([['type' => 'page', 'path' => 'pages/about'], ['type' => 'page', 'path' => 'pages/about/team'], ['type' => 'post', 'path' => 'posts/æbler og øl/første tur'], ['type' => 'post', 'path' => 'posts/æbler og øl/høst']], $answer['entries']);
        $this->assertSame('page, 11 files, with pages/about/team', $answer['changes'][0]['detail']);
        $this->assertDirectoryDoesNotExist("{$site}/pages/about");
        $this->assertDirectoryDoesNotExist("{$site}/posts/æbler og øl");
        $this->assertDirectoryExists("{$site}/posts/News/launch-day");
        $this->assertSame(0, $answer['check']['errors']);
    }

    #[Test]
    public function delete_refuses_paths_outside_the_site_and_anything_that_is_not_an_entry()
    {
        $site = SiteCopy::make('delete-refuse');
        $outside = SiteCopy::make('delete-outside');
        symlink($outside . '/posts', "{$site}/linked");
        $before = SiteCopy::hashes($outside);

        $refusals = [
            'posts/../../delete-outside/posts/News' => 'unsafe-path',
            "{$outside}/posts/News" => 'unsafe-path',
            'linked/News/*' => 'unsafe-path',
            'posts' => 'no-match',
            'posts/News/launch-day/content.md' => 'not-an-entry',
            'pages/nope' => 'no-match',
        ];

        foreach ($refusals as $path => $code) {
            [$exit, $answer] = $this->json($site, ['command' => 'delete', 'paths' => ['posts/News/launch-day', $path], '--yes' => true]);
            $this->assertSame([1, false, $code], [$exit, $answer['ok'], $answer['error']['code']], $path);
        }

        $this->assertDirectoryExists("{$site}/posts/News/launch-day", 'one bad argument deletes nothing');
        $this->assertSame($before, SiteCopy::hashes($outside));
        $this->assertSame("To remove every post: flatblog delete 'posts/*/*' (quoted).", $this->json($site, ['command' => 'delete', 'paths' => ['posts']])[1]['error']['hint']);
    }

    #[Test]
    public function add_images_copies_images_and_fills_a_new_posts_image_settings()
    {
        $site = SiteCopy::make('add-images');
        $this->flatblog($site, ['command' => 'create:post', 'category' => 'News', 'name' => 'With pictures']);
        $images = $this->images(['hero.png' => 'png', 'thumb.png' => 'png']);

        [$exit, $answer] = $this->json($site, ['command' => 'add:images', 'entry' => 'posts/News/with-pictures', 'files' => [$images['hero.png'], $images['thumb.png']], '--set' => ['thumbnail=thumb.png']]);

        $this->assertSame(0, $exit);
        $this->assertSame('posts/News/with-pictures', $answer['entry']);
        $this->assertSame([['name' => 'hero.png', 'path' => 'posts/News/with-pictures/images/hero.png', 'url' => '/images/hero.png'], ['name' => 'thumb.png', 'path' => 'posts/News/with-pictures/images/thumb.png', 'url' => '/images/thumb.png']], $answer['images']);
        $this->assertFileEquals($images['hero.png'], "{$site}/posts/News/with-pictures/images/hero.png");
        $this->assertStringContainsString("thumbnail: /images/thumb.png\n", file_get_contents("{$site}/posts/News/with-pictures/settings.yml"));
        $this->assertSame(0, $answer['check']['errors']);
        $this->assertSame(0, $answer['check']['warnings']);

        // Without --set, the placeholders create:post wrote get the first image.
        [, $fill] = $this->json($site, ['command' => 'create:post', 'category' => 'News', 'name' => 'Second']);
        [$exit, $filled] = $this->json($site, ['command' => 'add:images', 'entry' => 'posts/News/second/content.md', 'files' => [$images['thumb.png']], '--markdown' => true]);
        $this->assertSame(0, $exit);
        $settings = file_get_contents("{$site}/posts/News/second/settings.yml");
        foreach (['image', 'thumbnail', 'header_image'] as $key) {
            $this->assertStringContainsString("{$key}: /images/thumb.png\n", $settings);
        }
        $this->assertSame("Post Contents\n\n![](/images/thumb.png)\n", file_get_contents("{$site}/posts/News/second/content.md"));
    }

    #[Test]
    public function add_images_refuses_what_a_build_would_not_copy_and_overwrites_only_with_yes()
    {
        $site = SiteCopy::make('add-images-refuse');
        $images = $this->images(['secret.png' => 'text', 'photo.JPG' => 'png', 'launch.png' => 'png']);
        $entry = 'posts/News/launch-day';
        $before = SiteCopy::hashes($site);

        [$exit, $text] = $this->json($site, ['command' => 'add:images', 'entry' => $entry, 'files' => [$images['secret.png']]]);
        $this->assertSame([1, 'not-an-image'], [$exit, $text['error']['code']]);

        [$exit, $upper] = $this->json($site, ['command' => 'add:images', 'entry' => $entry, 'files' => [$images['photo.JPG']]]);
        $this->assertSame([1, 'not-copied'], [$exit, $upper['error']['code']]);

        [$exit, $outside] = $this->json($site, ['command' => 'add:images', 'entry' => '../add-images', 'files' => [$images['launch.png']]]);
        $this->assertSame([1, 'unsafe-path'], [$exit, $outside['error']['code']]);

        $outsideSite = SiteCopy::make('add-images-outside');
        symlink($outsideSite . '/posts', "{$site}/linked");
        [$exit, $linked] = $this->json($site, ['command' => 'add:images', 'entry' => 'linked/News/launch-day', 'files' => [$images['launch.png']]]);
        $this->assertSame([1, 'unsafe-path'], [$exit, $linked['error']['code']]);
        unlink("{$site}/linked");

        [$exit, $notEntry] = $this->json($site, ['command' => 'add:images', 'entry' => 'media', 'files' => [$images['launch.png']]]);
        $this->assertSame([1, 'not-an-entry'], [$exit, $notEntry['error']['code']]);

        // launch.png exists with other content: a dry run unless --yes.
        [$exit, $dry] = $this->json($site, ['command' => 'add:images', 'entry' => $entry, 'files' => [$images['launch.png']]]);
        $this->assertSame([0, true, 'replace'], [$exit, $dry['dryRun'], $dry['changes'][0]['action']]);
        $this->assertSame($before, SiteCopy::hashes($site));

        [$exit, $replaced] = $this->json($site, ['command' => 'add:images', 'entry' => $entry, 'files' => [$images['launch.png']], '--yes' => true]);
        $this->assertSame([0, false], [$exit, $replaced['dryRun']]);
        $this->assertFileEquals($images['launch.png'], "{$site}/{$entry}/images/launch.png");
    }

    /**
     * @param array<string, string> $files name => png or text
     *
     * @return array<string, string> name => absolute path, outside the site
     */
    private function images(array $files): array
    {
        $folder = __DIR__ . '/../temp/cli/images';
        SiteCopy::remove($folder);
        mkdir($folder, 0777, true);
        $paths = [];

        foreach ($files as $name => $kind) {
            $path = realpath($folder) . '/' . $name;
            if ($kind === 'png') {
                // A 1×1 PNG (no GD needed); the bytes after IEND make each file different.
                file_put_contents($path, base64_decode(self::PNG) . $name);
            } else {
                file_put_contents($path, "API_KEY=not-an-image\n");
            }
            $paths[$name] = $path;
        }

        return $paths;
    }
}
