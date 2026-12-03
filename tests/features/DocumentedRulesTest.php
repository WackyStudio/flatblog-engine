<?php

use duncan3dc\Laravel\BladeInstance;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WackyStudio\Flatblog\Builders\Builder;
use WackyStudio\Flatblog\Core\ApplicationFactory;
use WackyStudio\Flatblog\Diagnostics\BuildDiagnostics;
use WackyStudio\Flatblog\Exceptions\PostTemplatesMissingException;
use WackyStudio\Flatblog\Exceptions\FileReferencedInSettingsNotFoundException;
use WackyStudio\Flatblog\Exceptions\ImportedFileInSettingsFileNotFound;
use WackyStudio\Flatblog\Exceptions\InvalidDateGivenInSettingsFileException;
use WackyStudio\Flatblog\Exceptions\PostIsMissingContentException;
use WackyStudio\Flatblog\Exceptions\PostIsMissingSettingException;
use WackyStudio\Flatblog\Core\Config;
use WackyStudio\Flatblog\Output\BuildOutput;
use WackyStudio\Flatblog\Templates\LegacyBladeDirectives;

/**
 * Rules and quirks stated in docs/ (Wave 9) that no other test pins down.
 * Each test names the doc it backs. Small in-memory sites, so the fixture
 * site and its golden output stay untouched.
 */
class DocumentedRulesTest extends TestCase
{
    private $cache;

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir(__DIR__ . '/../temp/documented')) {
            mkdir(__DIR__ . '/../temp/documented', 0777, true);
        }
        // Blade includes compiled views by this exact path, so it must be canonical.
        $this->cache = realpath(__DIR__ . '/../temp/documented');
    }

    private function config(array $overrides = [], array $remove = []): string
    {
        $config = [
            'site-domain' => 'https://example.test',
            'posts' => [
                'prefix' => 'blog',
                'templates' => ['single' => 'post', 'all-posts' => 'list', 'single-category' => 'list', 'all-categories' => 'list'],
                'paginate-lists-at' => 10,
            ],
            'pages' => ['frontpage' => 'home'],
        ];

        $config = array_replace_recursive($config, $overrides);

        foreach ($remove as $path) {
            $keys = explode('.', $path);
            $last = array_pop($keys);
            $node = &$config;
            foreach ($keys as $key) {
                $node = &$node[$key];
            }
            unset($node[$last]);
            unset($node);
        }

        return \Symfony\Component\Yaml\Yaml::dump($config, 4);
    }

    private function post(string $title, string $date = "'2024-01-02'", array $extra = []): array
    {
        return [
            'settings.yml' => implode(PHP_EOL, array_merge([
                "title: {$title}", 'summary: s', 'image: /images/a.png', 'thumbnail: /images/a.png', 'alt: a',
                'content: file:content.md', "date: {$date}", 'featured_post: false', 'seo_title: t',
                'seo_description: d', 'seo_keywords: k', 'fb_url: f', 'header_image: h',
            ], $extra)),
            'content.md' => "Body of {$title}",
        ];
    }

    private function page(string $settings, array $files = []): array
    {
        return ['settings.yml' => $settings] + $files;
    }

    private function stage(array $structure): BuildOutput
    {
        $filesystem = $this->createFilesystem($structure);
        // A fresh application per site: services are frozen once used.
        $this->app = (new ApplicationFactory(require __DIR__ . '/../../src/dependencies.php'))->boot();
        $container = $this->app->getContainer();
        $container[Filesystem::class] = function () use ($filesystem) {
            return $filesystem;
        };
        $container[BladeInstance::class] = $container->factory(function () {
            return new BladeInstance(__DIR__ . '/../helpers/documented-site/resources/views', $this->cache, new LegacyBladeDirectives());
        });

        return $container[Builder::class]->stage();
    }

    private function json(BuildOutput $output, string $path)
    {
        $this->assertTrue($output->has($path), "{$path} was not built; built: " . implode(', ', array_keys($output->files())));

        return json_decode(trim($output->get($path)), true);
    }

    private function homePage(): array
    {
        return ['home' => $this->page("template: dump\ntitle: Home")];
    }

    // docs/config-yml.md

    #[Test]
    public function without_paginate_lists_at_the_posts_index_is_one_page()
    {
        $output = $this->stage([
            'config.yml' => $this->config([], ['posts.paginate-lists-at']),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One'), 'two' => $this->post('Two', "'2024-01-03'")]],
        ]);

        $this->assertSame(['Two', 'One'], $this->json($output, 'blog/index.html')['posts']);
        $this->assertNotContains('currentPage', $this->json($output, 'blog/index.html')['vars']);
        $this->assertFalse($output->has('blog/page/2/index.html'));
        $this->assertTrue($output->has('blog/news/one/index.html'));
        $this->assertTrue($output->has('blog/categories/index.html'));
        $this->assertTrue($this->app->getContainer()[BuildDiagnostics::class]->isClean());
    }

    public static function invalidPerPage(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'below one' => [0.5], 'text' => ['ten'], 'boolean' => [true]];
    }

    #[Test]
    #[DataProvider('invalidPerPage')]
    public function a_paginate_lists_at_that_cannot_paginate_warns_and_builds_one_index_page($value)
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['paginate-lists-at' => $value]]),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One'), 'two' => $this->post('Two', "'2024-01-03'")]],
        ]);

        $this->assertSame(['Two', 'One'], $this->json($output, 'blog/index.html')['posts']);
        $entries = $this->app->getContainer()[BuildDiagnostics::class]->siteEntries();
        $this->assertCount(1, $entries);
        $this->assertSame('config.yml', $entries[0]['location']);
        $this->assertStringContainsString('posts.paginate-lists-at must be a number of 1 or more', $entries[0]['message']);
    }

    #[Test]
    public function a_fractional_paginate_lists_at_paginates_by_its_whole_part_as_before()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['paginate-lists-at' => 1.5]]),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One'), 'two' => $this->post('Two', "'2024-01-03'")]],
        ]);

        $this->assertSame(['Two'], $this->json($output, 'blog/index.html')['posts']);
        $this->assertSame([], $this->app->getContainer()[BuildDiagnostics::class]->siteEntries());
    }

    #[Test]
    public function a_quoted_paginate_lists_at_still_paginates()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['paginate-lists-at' => '1']]),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One'), 'two' => $this->post('Two', "'2024-01-03'")]],
        ]);

        $this->assertSame(['Two'], $this->json($output, 'blog/index.html')['posts']);
        $this->assertSame(['One'], $this->json($output, 'blog/page/2/index.html')['posts']);
        $this->assertTrue($this->app->getContainer()[BuildDiagnostics::class]->isClean());
    }

    #[Test]
    public function without_a_prefix_single_posts_have_none_while_lists_and_the_sitemap_use_posts()
    {
        $output = $this->stage([
            'config.yml' => $this->config([], ['posts.prefix']),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One')]],
        ]);

        $this->assertTrue($output->has('news/one/index.html'));
        $this->assertTrue($output->has('posts/index.html'));
        $this->assertTrue($output->has('posts/news/index.html'));
        $this->assertTrue($output->has('posts/categories/index.html'));
        $this->assertSame('posts/news', $this->json($output, 'news/one/index.html')['categoryLink']);
        $this->assertSame(
            ['https://example.test/news/one', 'https://example.test/posts', 'https://example.test/posts/categories', 'https://example.test'],
            explode(PHP_EOL, $output->get('sitemap.txt'))
        );
    }

    #[Test]
    public function an_empty_prefix_puts_the_lists_at_the_root_and_keeps_its_sitemap_urls()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['prefix' => '']]),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One')]],
        ]);

        $this->assertTrue($output->has('news/one/index.html'));
        $this->assertTrue($output->has('/categories/index.html'));
        $this->assertSame(
            ['https://example.test/news/one', 'https://example.test/', 'https://example.test//categories', 'https://example.test'],
            explode(PHP_EOL, $output->get('sitemap.txt'))
        );
    }

    #[Test]
    public function a_site_without_posts_still_needs_post_templates_and_gets_an_empty_index_and_category_list()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
        ]);

        $this->assertSame([], $this->json($output, 'blog/index.html')['posts']);
        $this->assertTrue($output->has('blog/categories/index.html'));
    }

    #[Test]
    public function missing_post_templates_fail_with_one_message_naming_the_keys_needed()
    {
        $warnings = [];
        set_error_handler(function ($severity, $message) use (&$warnings) {
            $warnings[] = $message;

            return true;
        });

        try {
            try {
                $this->stage(['config.yml' => $this->config([], ['posts.templates']), 'pages' => $this->homePage()]);
                $this->fail('A site without posts.templates built');
            } catch (PostTemplatesMissingException $e) {
                // Without posts only the index and the category list are rendered.
                $this->assertSame('config.yml has no posts.templates.all-posts, posts.templates.all-categories. Add them under posts.templates: the name of a view in resources/views.', $e->getMessage());
            }

            try {
                $this->stage([
                    'config.yml' => $this->config([], ['posts.templates.single', 'posts.templates.single-category']),
                    'pages' => $this->homePage(),
                    'posts' => ['News' => ['one' => $this->post('One')]],
                ]);
                $this->fail('A post built without posts.templates.single');
            } catch (PostTemplatesMissingException $e) {
                $this->assertSame('config.yml has no posts.templates.single, posts.templates.single-category. Add them under posts.templates: the name of a view in resources/views.', $e->getMessage());
            }
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
    }

    #[Test]
    public function the_sitemap_lists_posts_the_index_the_category_list_and_pages_with_the_frontpage_as_the_domain()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage() + ['about' => $this->page('template: dump')],
            'posts' => ['News' => ['one' => $this->post('One')]],
        ]);

        $this->assertSame(
            "https://example.test/blog/news/one\nhttps://example.test/blog\nhttps://example.test/blog/categories\nhttps://example.test/about\nhttps://example.test",
            str_replace(PHP_EOL, "\n", $output->get('sitemap.txt'))
        );
    }

    // docs/urls.md

    #[Test]
    public function page_urls_are_the_folder_path_lowercased_for_ascii_only_with_spaces_kept()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage() + [
                'About Us' => $this->page('template: dump') + ['Æble Team' => $this->page('template: dump')],
            ],
        ]);

        $this->assertTrue($output->has('index.html'));
        $this->assertTrue($output->has('about us/index.html'));
        $this->assertTrue($output->has('about us/Æble team/index.html'));
    }

    #[Test]
    public function the_frontpage_can_be_a_nested_page_and_is_built_only_at_the_root()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['pages' => ['frontpage' => 'site/start']]),
            'pages' => ['site' => ['start' => $this->page("template: dump\ntitle: Start")]],
        ]);

        $this->assertSame('Start', $this->json($output, 'index.html')['title']);
        $this->assertFalse($output->has('site/start/index.html'));
    }

    #[Test]
    public function post_urls_are_slugified_and_the_category_is_the_first_folder_with_a_capital_letter()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
            'posts' => ['big news' => ['Sub Folder' => ['My Post' => $this->post('Mine')]]],
        ]);

        $post = $this->json($output, 'blog/big-news/sub-folder/my-post/index.html');
        $this->assertSame('Big news', $post['category']);
        $this->assertSame('blog/big-news', $post['categoryLink']);
        $this->assertSame('My Post', $post['slugTitle']);
        $this->assertTrue($output->has('blog/big-news/index.html'));
    }

    #[Test]
    public function lists_are_newest_first_and_only_the_first_paginated_page_gets_categories()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['paginate-lists-at' => 2]]),
            'pages' => $this->homePage(),
            'posts' => ['News' => [
                'a' => $this->post('Old', "'2020-01-01'"),
                'b' => $this->post('New', "'2024-01-01'"),
                'c' => $this->post('Mid', "'2022-01-01'"),
            ]],
        ]);

        $first = $this->json($output, 'blog/index.html');
        $second = $this->json($output, 'blog/page/2/index.html');

        $this->assertSame(['New', 'Mid'], $first['posts']);
        $this->assertSame([1, 2], [$first['currentPage'], $first['totalPages']]);
        $this->assertSame(['News:3'], array_values($first['categories']));
        $this->assertSame(['Old'], $second['posts']);
        $this->assertNotContains('categories', $second['vars']);
        $this->assertFalse($output->has('blog/page/1/index.html'));
    }

    #[Test]
    public function lists_that_fit_on_one_page_get_no_page_numbers()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['paginate-lists-at' => 2]]),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['a' => $this->post('A'), 'b' => $this->post('B')]],
        ]);

        $this->assertSame(['posts', 'categories', 'config'], $this->json($output, 'blog/index.html')['vars']);
        $this->assertSame(['category', 'posts', 'categories', 'config'], $this->json($output, 'blog/news/index.html')['vars']);
        $this->assertSame(['categories', 'config'], $this->json($output, 'blog/categories/index.html')['vars']);
    }

    // docs/settings-yml.md and docs/templates.md

    #[Test]
    public function page_settings_become_template_variables_except_template_and_config()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\ntitle: Home\nconfig: mine\nempty:\nnested:\n  list: [1, 2]")],
        ]);

        $vars = $this->json($output, 'index.html');
        $this->assertSame('WackyStudio\Flatblog\Core\Config', $vars['config']);
        $this->assertArrayNotHasKey('template', $vars);
        $this->assertSame('', $vars['empty']);
        $this->assertSame(['list' => [1, 2]], $vars['nested']);
    }

    #[Test]
    public function post_templates_get_only_post_and_config_and_unknown_post_keys_are_dropped()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One', "'2024-01-02'", ['extra_key: hello'])]],
        ]);

        $post = $this->json($output, 'blog/news/one/index.html');
        $this->assertSame(['post', 'config'], $post['vars']);
        $this->assertFalse($post['extra']);
    }

    #[Test]
    public function an_empty_required_post_key_passes_but_a_missing_one_fails()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One', "'2024-01-02'", ['seo_keywords:'])]],
        ]);
        $this->assertTrue($output->has('blog/news/one/index.html'));

        $post = $this->post('Two');
        $post['settings.yml'] = str_replace("alt: a\n", '', $post['settings.yml']);

        $this->expectException(PostIsMissingContentException::class);
        $this->expectExceptionMessage('Post is missing alt');
        $this->stage(['config.yml' => $this->config(), 'pages' => $this->homePage(), 'posts' => ['News' => ['two' => $post]]]);
    }

    #[Test]
    public function an_unquoted_date_fails_and_a_quoted_date_may_carry_a_time()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One', "'2024-01-02 14:30'")]],
        ]);
        $this->assertSame('2024-01-02 14:30', $this->json($output, 'blog/news/one/index.html')['date']);

        $this->expectException(InvalidDateGivenInSettingsFileException::class);
        $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['one' => $this->post('One', '2024-01-02')]],
        ]);
    }

    #[Test]
    public function related_names_post_folders_and_an_unknown_one_is_null()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
            'posts' => [
                'News' => ['first-post' => $this->post('First')],
                'Tips' => ['second' => $this->post('Second', "'2024-01-02'", ['related:', '  - first-post', '  - First', '  - missing'])],
            ],
        ]);

        $this->assertSame(['First', null, null], $this->json($output, 'blog/tips/second/index.html')['relations']);
    }

    // docs/references.md

    #[Test]
    public function file_references_resolve_anywhere_and_only_md_files_become_html()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page(
                "template: dump\ncontent: file:intro.md\nsidebar:\n  body: file:side.md\n  download: file:brochure.pdf",
                ['intro.md' => '*hi*', 'side.md' => '**side**', 'brochure.pdf' => 'pdf']
            )],
        ]);

        $vars = $this->json($output, 'index.html');
        $this->assertSame("<p><em>hi</em></p>", $vars['content']);
        $this->assertSame("<p><strong>side</strong></p>", $vars['sidebar']['body']);
        $this->assertSame('File:pages/home/brochure.pdf', $vars['sidebar']['download']);
    }

    #[Test]
    public function any_text_containing_file_colon_is_treated_as_a_reference()
    {
        $this->expectException(FileReferencedInSettingsNotFoundException::class);
        $this->expectExceptionMessage('Could not find here file referenced in settings for pages/home');

        $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\nnote: 'See our profile: here'")],
        ]);
    }

    #[Test]
    public function dir_references_key_files_by_name_without_extension_and_do_not_recurse()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\ngallery: dir:gallery", ['gallery' => [
                'one.md' => '*one*',
                'two.jpg' => 'jpg',
                'two.png' => 'png',
                'sub' => ['three.png' => 'png'],
            ]])],
        ]);

        $this->assertSame(
            ['one' => "<p><em>one</em></p>", 'two' => 'File:pages/home/gallery/two.png'],
            $this->json($output, 'index.html')['gallery']
        );
    }

    #[Test]
    public function imports_are_pasted_as_text_before_yaml_is_parsed()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\nnested:\n  @import(part.yml)", ['part.yml' => "a: 1\nb: 2"])],
        ]);

        $vars = $this->json($output, 'index.html');
        // Only the first imported line is indented by the import's own indentation.
        $this->assertSame(['a' => 1], $vars['nested']);
        $this->assertSame(2, $vars['b']);
    }

    #[Test]
    public function an_import_in_a_yaml_comment_still_runs()
    {
        $this->expectException(ImportedFileInSettingsFileNotFound::class);

        $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\n# @import(missing.yml)")],
        ]);
    }

    // More of docs/config-yml.md

    #[Test]
    public function the_frontpage_ignores_ascii_case_but_not_non_ascii_case()
    {
        foreach (['Home', 'home', 'HOME'] as $frontpage) {
            $output = $this->stage([
                'config.yml' => $this->config(['pages' => ['frontpage' => $frontpage]]),
                'pages' => ['Home' => $this->page('template: dump'), 'about' => $this->page('template: dump')],
            ]);

            $this->assertTrue($output->has('index.html'), $frontpage);
            $this->assertFalse($output->has('home/index.html'), $frontpage);
            $this->assertStringEndsWith("https://example.test/about\nhttps://example.test", str_replace(PHP_EOL, "\n", $output->get('sitemap.txt')), $frontpage);
        }

        $output = $this->stage([
            'config.yml' => $this->config(['pages' => ['frontpage' => 'Æbler']]),
            'pages' => ['æbler' => $this->page('template: dump')],
        ]);

        $this->assertFalse($output->has('index.html'));
        $this->assertTrue($output->has('æbler/index.html'));
    }

    #[Test]
    public function only_the_boolean_true_skips_the_sitemap()
    {
        $site = ['pages' => $this->homePage()];

        $this->assertFalse($this->stage($site + ['config.yml' => $this->config() . "skip-sitemap: true\n"])->has('sitemap.txt'));
        $this->assertTrue($this->stage($site + ['config.yml' => $this->config() . "skip-sitemap: 'true'\n"])->has('sitemap.txt'));
    }

    #[Test]
    public function every_build_needs_a_config_file()
    {
        // The real (local) adapter says `config.yml`, the in-memory one `/config.yml`.
        $this->expectExceptionMessageMatches('#Unable to read file from location: /?config\.yml#');

        $this->stage(['pages' => $this->homePage()]);
    }

    #[Test]
    public function config_values_are_not_references()
    {
        $filesystem = $this->createFilesystem(['config.yml' => "footer: file:footer.md\nnote: dir:x"]);

        $this->assertSame('file:footer.md', (new Config($filesystem))->get('footer'));
    }

    // More of docs/settings-yml.md

    public static function requiredPostKeys(): array
    {
        return [
            'title' => ['title', 'Post is missing title'],
            'summary' => ['summary', 'Post is missing summary'],
            'image' => ['image', 'Post is missing image'],
            'thumbnail' => ['thumbnail', 'Post is missing thumbnail'],
            'content' => ['content', 'Post is missing content'],
            'alt' => ['alt', 'Post is missing alt'],
            'featured_post' => ['featured_post', 'Post is missing featured post'],
            'seo_title' => ['seo_title', 'Post is missing seo title'],
            'seo_description' => ['seo_description', 'Post is missing seo description'],
            'seo_keywords' => ['seo_keywords', 'Post is missing seo keywords'],
            'fb_url' => ['fb_url', 'Post is missing facebook url'],
            'header_image' => ['header_image', 'Post is missing header image'],
        ];
    }

    #[Test]
    #[DataProvider('requiredPostKeys')]
    public function each_required_post_key_has_its_own_message(string $key, string $message)
    {
        $post = $this->post('One');
        $post['settings.yml'] = preg_replace("/^{$key}: .*\n?/m", '', $post['settings.yml']);

        // Every missing key is a PostIsMissingSettingException that names the post's settings file.
        $this->expectException(PostIsMissingSettingException::class);
        $this->expectExceptionMessage("{$message}: posts/News/one/settings.yml");
        $this->stage(['config.yml' => $this->config(), 'pages' => $this->homePage(), 'posts' => ['News' => ['one' => $post]]]);
    }

    // More of docs/references.md

    #[Test]
    public function file_references_work_in_lists()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\nblocks:\n  - file:a.md\n  - plain", ['a.md' => 'A'])],
        ]);

        $this->assertSame(['<p>A</p>', 'plain'], $this->json($output, 'index.html')['blocks']);
    }

    #[Test]
    public function imports_ignore_case_and_the_first_of_two_equal_keys_wins()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\ntitle: First\n@IMPORT(more.yml)", ['more.yml' => "title: Second\nextra: 1"])],
        ]);

        $vars = $this->json($output, 'index.html');
        $this->assertSame('First', $vars['title']);
        $this->assertSame(1, $vars['extra']);
    }

    #[Test]
    public function imports_do_not_nest()
    {
        $this->expectExceptionMessage('@import(b.yml)');

        $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\n@import(a.yml)", ['a.yml' => "x: 1\n@import(b.yml)", 'b.yml' => 'y: 2'])],
        ]);
    }

    #[Test]
    public function two_imports_on_one_line_are_read_as_one()
    {
        $this->expectException(ImportedFileInSettingsFileNotFound::class);
        $this->expectExceptionMessage('pages/home/a.yml) and @import(b.yml');

        $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\n@import(a.yml) and @import(b.yml)", ['a.yml' => 'x: 1', 'b.yml' => 'y: 2'])],
        ]);
    }

    // More of docs/urls.md

    #[Test]
    public function posts_with_the_same_date_keep_folder_order_and_category_pages_are_neither_sorted_nor_paginated()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['paginate-lists-at' => 2]]),
            'pages' => $this->homePage(),
            'posts' => ['News' => [
                'a' => $this->post('A', "'2020-01-01'"),
                'b' => $this->post('B', "'2024-01-01'"),
                'c' => $this->post('C', "'2020-01-01'"),
            ]],
        ]);

        $this->assertSame(['B', 'A'], $this->json($output, 'blog/index.html')['posts']);
        $this->assertSame(['C'], $this->json($output, 'blog/page/2/index.html')['posts']);
        $this->assertSame(['A', 'B', 'C'], $this->json($output, 'blog/news/index.html')['posts']);
        $this->assertFalse($output->has('blog/news/page/2/index.html'));
    }

    #[Test]
    public function two_posts_whose_paths_slugify_alike_share_a_url_and_the_later_wins()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => $this->homePage(),
            'posts' => ['News' => ['My Post' => $this->post('Spaced'), 'my-post' => $this->post('Dashed')]],
        ]);

        $this->assertSame('my-post', $this->json($output, 'blog/news/my-post/index.html')['slugTitle']);
    }

    // docs/images-and-media.md

    #[Test]
    public function only_the_top_of_an_images_folder_is_copied_flat_by_default()
    {
        $output = $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page('template: dump', ['images' => [
                'hero.jpg' => 'jpg', 'big.JPG' => 'JPG', 'photo.jpeg' => 'jpeg', 'notes.txt' => 'txt', 'sub' => ['deep.png' => 'png'],
            ]])],
        ]);

        $images = array_values(array_filter(array_keys($output->files()), function ($path) {
            return strpos($path, 'images/') === 0;
        }));
        $this->assertSame(['images/hero.jpg'], $images);
    }

    #[Test]
    public function any_text_containing_dir_colon_is_treated_as_a_reference()
    {
        $this->expectException(\WackyStudio\Flatblog\Exceptions\DirectoryReferenceInSettingsNotFoundException::class);

        $this->stage([
            'config.yml' => $this->config(),
            'pages' => ['home' => $this->page("template: dump\nnote: 'Ask the dir: here'")],
        ]);
    }

    #[Test]
    public function a_category_template_can_sort_its_posts_by_date()
    {
        $output = $this->stage([
            'config.yml' => $this->config(['posts' => ['templates' => ['single-category' => 'sorted-category']]]),
            'pages' => $this->homePage(),
            'posts' => ['News' => [
                'a' => $this->post('Old', "'2020-01-01'"),
                'b' => $this->post('New', "'2024-01-01'"),
                'c' => $this->post('Mid', "'2022-01-01'"),
            ]],
        ]);

        $this->assertSame('array:New,Mid,Old,', trim($output->get('blog/news/index.html')));
    }
}
