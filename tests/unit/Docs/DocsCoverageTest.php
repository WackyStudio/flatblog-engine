<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The ledger of documented rules (Wave 9): each rule, quoted from its doc, with
 * the test or fixture file that proves it. A rule whose wording changes, or a
 * test that is renamed or removed, fails here, so docs and tests stay in step.
 *
 * Covered by:
 * - `tests/<file>.php::<method>`: the test method must exist in that file.
 * - `fixture:<path>`: the fixture site (tests/fixtures/site, built by the golden
 *   harness) must hold that path.
 */
class DocsCoverageTest extends PHPUnit\Framework\TestCase
{
    const RULES = 'tests/features/DocumentedRulesTest.php';
    const BLADE = 'tests/unit/Templates/BladeSubsetTest.php';

    public static function ledger(): array
    {
        $rules = self::RULES;
        $blade = self::BLADE;

        return [
            // config-yml.md
            ['config-yml.md', 'Every build needs it', "{$rules}::every_build_needs_a_config_file"],
            ['config-yml.md', 'Exactly `true` (the YAML boolean) skips `build/sitemap.txt`', "{$rules}::only_the_boolean_true_skips_the_sitemap"],
            ['config-yml.md', 'are required **even on a site without posts**', "{$rules}::a_site_without_posts_still_needs_post_templates_and_gets_an_empty_index_and_category_list"],
            ['config-yml.md', 'which returns `null` for a missing key', 'tests/unit/Core/ConfigTest.php::it_returns_null_if_no_value_are_found_for_keys'],
            ['config-yml.md', '`$config->get(\'dot.path\')`', 'tests/unit/Core/ConfigTest.php::it_gets_config_values_by_dot_notations'],
            ['config-yml.md', 'the first value wins, unless it is empty (`null`)', 'tests/unit/Settings/LegacyYamlTest.php::a_later_value_replaces_an_earlier_null_and_keeps_its_position'],
            ['config-yml.md', 'An unknown `markdown` value stops the build', 'tests/unit/Parsers/CommonMarkContentParserTest.php::an_unknown_parser_name_fails_with_a_clear_message'],
            ['config-yml.md', 'the post index (`/<prefix>/`) lists every post on one page', "{$rules}::without_paginate_lists_at_the_posts_index_is_one_page"],
            ['config-yml.md', 'does the same and raises a site warning', "{$rules}::a_paginate_lists_at_that_cannot_paginate_warns_and_builds_one_index_page"],
            ['config-yml.md', 'one message naming the missing keys', "{$rules}::missing_post_templates_fail_with_one_message_naming_the_keys_needed"],
            ['config-yml.md', 'single posts get no prefix (`/news/hello/`)', "{$rules}::without_a_prefix_single_posts_have_none_while_lists_and_the_sitemap_use_posts"],
            ['config-yml.md', 'An empty `prefix: \'\'` puts the lists at the root', "{$rules}::an_empty_prefix_puts_the_lists_at_the_root_and_keeps_its_sitemap_urls"],
            ['config-yml.md', 'ASCII case doesn\'t matter: `Home` matches `pages/Home` and `pages/home`.', "{$rules}::the_frontpage_ignores_ascii_case_but_not_non_ascii_case"],
            ['config-yml.md', '`pages.frontpage` with non-ASCII capitals** (`Æbler` for `pages/æbler`) never matches', "{$rules}::the_frontpage_ignores_ascii_case_but_not_non_ascii_case"],
            ['config-yml.md', '`skip-sitemap: \'true\'` (a quoted string) does not skip', "{$rules}::only_the_boolean_true_skips_the_sitemap"],
            ['config-yml.md', 'restarts the process', 'tests/unit/Watch/RestartRuleTest.php::site_relative_paths'],
            ['references.md', 'References work only in `settings.yml`, never in `config.yml`', "{$rules}::config_values_are_not_references"],

            // settings-yml.md
            ['settings-yml.md', 'at any depth, is an entry when it holds a `settings.yml`', 'tests/unit/Factories/RawEntityFactoryTest.php::it_walks_through_directories_recursive_to_find_settings_file_an_therefore_a_raw_entity'],
            ['settings-yml.md', 'An empty value (`key:`) becomes the empty string', "{$rules}::page_settings_become_template_variables_except_template_and_config"],
            ['settings-yml.md', 'Missing: `Page is missing template`', 'tests/unit/Factories/PageEntityFactoryTest.php::it_throws_missing_template_if_template_is_missing_from_settings'],
            ['settings-yml.md', 'Becomes a template variable with the same name', "{$rules}::page_settings_become_template_variables_except_template_and_config"],
            ['settings-yml.md', 'A missing key (or `null`) stops the build with the message shown', "{$rules}::an_empty_required_post_key_passes_but_a_missing_one_fails"],
            ['settings-yml.md', 'followed by the post\'s settings file (`Post is missing alt: posts/News/launch/settings.yml`)', "{$rules}::each_required_post_key_has_its_own_message"],
            ['settings-yml.md', '`Post is missing facebook url`', "{$rules}::each_required_post_key_has_its_own_message"],
            ['settings-yml.md', 'the `settings.yml` file\'s modification time', 'tests/unit/Factories/PostDateTimezoneTest.php::an_mtime_just_before_midnight_utc_is_dated_the_next_day_in_the_default_timezone'],
            ['settings-yml.md', '`\'2024-03-01 14:30\'`', "{$rules}::an_unquoted_date_fails_and_a_quoted_date_may_carry_a_time"],
            ['settings-yml.md', 'or `null` when no folder has that exact name', "{$rules}::related_names_post_folders_and_an_unknown_one_is_null"],
            ['settings-yml.md', '**Any other key in a post\'s `settings.yml` is dropped.**', "{$rules}::post_templates_get_only_post_and_config_and_unknown_post_keys_are_dropped"],
            ['settings-yml.md', 'writes all twelve required keys', 'tests/unit/Makers/PostMakerTest.php::a_new_post_has_every_required_key_and_builds_as_it_is'],
            ['settings-yml.md', '**Unquoted dates fail.**', "{$rules}::an_unquoted_date_fails_and_a_quoted_date_may_carry_a_time"],
            ['settings-yml.md', '`related:` must be a list.', 'tests/unit/Factories/PostEntityFactoryTest.php::it_throws_exception_if_relations_given_in_settings_is_not_correct'],
            ['settings-yml.md', 'Repeated keys follow symfony/yaml 3.2', 'tests/unit/Settings/LegacyYamlTest.php::the_first_value_of_a_duplicated_key_wins'],

            // references.md
            ['references.md', 'The file at exactly `<entry folder>/<path>` is used', 'tests/unit/Settings/SettingsReferencesHandlerTest.php::a_file_reference_resolves_to_the_exact_path_before_a_nested_or_partial_match'],
            ['references.md', 'whose path *contains* `<path>` is used', 'tests/unit/Settings/SettingsReferencesHandlerTest.php::a_file_reference_without_an_exact_match_still_finds_the_file_as_before'],
            ['references.md', 'Not found: `Could not find <path> file referenced', 'tests/unit/Settings/SettingsReferencesHandlerTest.php::it_throws_exception_if_a_reference_to_a_file_cannot_be_found'],
            ['references.md', 'A `.md` file becomes its HTML', "{$rules}::file_references_resolve_anywhere_and_only_md_files_become_html"],
            ['references.md', 'Any other file becomes a `File` object', 'fixture:resources/views/page.blade.php'],
            ['references.md', 'References work at any depth: in nested mappings and in lists.', "{$rules}::file_references_work_in_lists"],
            ['references.md', 'Subfolders are ignored.', "{$rules}::dir_references_key_files_by_name_without_extension_and_do_not_recurse"],
            ['references.md', 'the one later in listing order (alphabetical, case-insensitive) wins', "{$rules}::dir_references_key_files_by_name_without_extension_and_do_not_recurse"],
            ['references.md', 'An empty or missing folder: `Could not find <folder> directory', 'tests/unit/Settings/SettingsReferencesHandlerTest.php::it_throws_exception_if_a_reference_to_a_directory_cannot_be_found'],
            ['references.md', 'Case is ignored (`@IMPORT(` works)', "{$rules}::imports_ignore_case_and_the_first_of_two_equal_keys_wins"],
            ['references.md', 'It is not re-indented', "{$rules}::imports_are_pasted_as_text_before_yaml_is_parsed"],
            ['references.md', 'Imports don\'t nest', "{$rules}::imports_do_not_nest"],
            ['references.md', 'the first one in the combined text wins', "{$rules}::imports_ignore_case_and_the_first_of_two_equal_keys_wins"],
            ['references.md', 'the build stops with the missing path as the message', "{$rules}::an_import_in_a_yaml_comment_still_runs"],
            ['references.md', '**Any text containing `file:` or `dir:` is a reference**', "{$rules}::any_text_containing_file_colon_is_treated_as_a_reference"],
            ['references.md', 'A quoted `\'file: content.md\'` is the same; the same goes for `dir:`.', 'tests/unit/Settings/SettingsReferencesHandlerTest.php::spaces_around_a_reference_path_are_not_part_of_it'],
            ['references.md', 'Any text containing `file:` or `dir:` is a reference', "{$rules}::any_text_containing_dir_colon_is_treated_as_a_reference"],
            ['references.md', '`@import` runs inside YAML comments too', "{$rules}::an_import_in_a_yaml_comment_still_runs"],
            ['references.md', 'is read as one import of `a.yml) and @import(b.yml`', "{$rules}::two_imports_on_one_line_are_read_as_one"],
            ['references.md', 'adds meta: {description', 'fixture:pages/about/meta.yml'],
            ['references.md', 'gallery: dir:', 'fixture:pages/about/team/gallery/caption.md'],

            // templates.md
            ['templates.md', 'one folder per engine version, so an engine upgrade recompiles them by itself', 'tests/features/CompiledViewFolderTest.php::views_compiled_by_another_engine_version_are_not_used'],
            ['templates.md', 'every key of its `settings.yml` except `template`', "{$rules}::page_settings_become_template_variables_except_template_and_config"],
            ['templates.md', '| `posts.templates.single` | `$post` |', "{$rules}::post_templates_get_only_post_and_config_and_unknown_post_keys_are_dropped"],
            ['templates.md', 'when paginated also `$currentPage`, `$totalPages`', "{$rules}::lists_are_newest_first_and_only_the_first_paginated_page_gets_categories"],
            ['templates.md', '`$category` (its name), `$posts`, `$categories`', "{$rules}::lists_that_fit_on_one_page_get_no_page_numbers"],
            ['templates.md', 'only page 1 gets `$categories`', "{$rules}::lists_are_newest_first_and_only_the_first_paginated_page_gets_categories"],
            ['templates.md', 'and `$flatblogImages` when `config.yml` has `images:`', 'tests/features/ImagePipelineBuildTest.php::variants_are_made_staged_and_offered_to_templates'],
            ['templates.md', '`categoryLink` (`blog/news`)', "{$rules}::post_urls_are_slugified_and_the_category_is_the_first_folder_with_a_capital_letter"],
            ['templates.md', 'does **not** double-encode', $blade . '::blade_5_2_constructs_work'],
            ['templates.md', '`{{-- comment --}}` is removed together with the newline after it', 'tests/unit/Templates/LegacyBladeDirectivesTest.php::comments_swallow_the_following_newline'],
            ['templates.md', 'Not supported, printed as plain text', $blade . '::newer_directives_and_component_tags_stay_text'],
            ['templates.md', '`@vite([...])`, the one directive added since 5.2', 'tests/unit/Templates/ViteDirectiveTest.php::the_directive_prints_manifest_tags_indented_and_keeps_the_newline'],
            ['templates.md', '`@extends`', $blade . '::extends_and_yield_build_layouts'],
            ['templates.md', '**Undefined variables don\'t break the page**', 'tests/features/BuildDiagnosticsTest.php::warnings_are_kept_out_of_the_html_and_summarised_per_template'],
            ['templates.md', 'it prints `\'default\'` when `$x` is not set', $blade . '::the_5_2_echo_default_with_or_prints_the_default_when_the_value_is_not_set'],
            ['templates.md', 'A directive right after a letter or digit is text', $blade . '::a_directive_right_after_a_letter_or_digit_is_text'],
            ['templates.md', '`@empty(...)` works only as part of `@forelse`', $blade . '::empty_outside_forelse_breaks_the_view'],
            ['templates.md', 'fail with `Call to undefined function app()`', $blade . '::directives_that_need_laravel_fail'],
            ['templates.md', 'A page key named `config` is hidden by `$config`', "{$rules}::page_settings_become_template_variables_except_template_and_config"],
            ['templates.md', 'Category pages list their posts in folder order', "{$rules}::posts_with_the_same_date_keep_folder_order_and_category_pages_are_neither_sorted_nor_paginated"],
            ['templates.md', '@foreach(collect($posts)->sortByDesc(function ($p) { return $p->date; }) as $post)', "{$rules}::a_category_template_can_sort_its_posts_by_date"],
            ['templates.md', '`$posts` and `$categories` are plain PHP arrays.', "{$rules}::a_category_template_can_sort_its_posts_by_date"],
            ['templates.md', 'A template saved twice within one second', 'tests/features/RebuildInOneProcessTest.php::a_template_saved_twice_in_one_second_is_picked_up_both_times'],

            // urls.md
            ['urls.md', 'Nested folders give nested URLs', 'tests/features/PagesBuilderTest.php::it_builds_subpages'],
            ['urls.md', 'The path is lowercased for `A`–`Z` only', "{$rules}::page_urls_are_the_folder_path_lowercased_for_ascii_only_with_spaces_kept"],
            ['urls.md', 'It can be nested (`frontpage: site/start`)', "{$rules}::the_frontpage_can_be_a_nested_page_and_is_built_only_at_the_root"],
            ['urls.md', '`æ` → `ae`, `ø` → `oe`, `å` → `aa`', 'tests/features/PostBuilderTest.php::it_builds_single_posts_with_correct_url_key_and_respects_danish_letters'],
            ['urls.md', 'The category is always the first folder', "{$rules}::post_urls_are_slugified_and_the_category_is_the_first_folder_with_a_capital_letter"],
            ['urls.md', 'first letter capitalised (`news` → `News`, `æbler` → `Æbler`)', 'tests/features/PathFixesTest.php::category_titles_are_capitalised_multibyte_safe_and_post_paths_do_not_move'],
            ['urls.md', 'there is no `/page/1/`', "{$rules}::lists_are_newest_first_and_only_the_first_paginated_page_gets_categories"],
            ['urls.md', 'Posts with the same date keep folder order', "{$rules}::posts_with_the_same_date_keep_folder_order_and_category_pages_are_neither_sorted_nor_paginated"],
            ['urls.md', 'Category pages are not paginated', "{$rules}::posts_with_the_same_date_keep_folder_order_and_category_pages_are_neither_sorted_nor_paginated"],
            ['urls.md', 'in this order: every post, the post index, the category list, every page', "{$rules}::the_sitemap_lists_posts_the_index_the_category_list_and_pages_with_the_frontpage_as_the_domain"],
            ['urls.md', '`pages/` and `posts/` are removed anywhere in a path', 'tests/features/PathFixesTest.php::inner_posts_and_pages_segments_are_still_stripped_so_existing_urls_do_not_move'],
            ['urls.md', 'the later one wins silently', "{$rules}::two_posts_whose_paths_slugify_alike_share_a_url_and_the_later_wins"],
            ['urls.md', '`build/blog/aebler-og-oel/hoest/index.html`', 'fixture:posts/æbler og øl/høst/settings.yml'],
            ['urls.md', '8 posts, `paginate-lists-at: 3`', 'fixture:config.yml'],

            // images-and-media.md
            ['images-and-media.md', 'only `jpg png gif bmp svg webp` are copied, and the extension is case-sensitive', "{$rules}::only_the_top_of_an_images_folder_is_copied_flat_by_default"],
            ['images-and-media.md', 'subfolders of `images/` are not copied', "{$rules}::only_the_top_of_an_images_folder_is_copied_flat_by_default"],
            ['images-and-media.md', 'A dropped image whose file size differs raises a site warning', 'tests/features/ImagePipelineBuildTest.php::a_dropped_duplicate_is_reported_only_when_its_size_differs'],
            ['images-and-media.md', 'subfolders included, with the same paths and names', 'tests/features/MediaFolderBuilderTest.php::it_copies_subfolders_of_media_recursively_keeping_their_paths'],
            ['images-and-media.md', 'No `media/` folder is fine.', 'tests/features/MediaFolderBuilderTest.php::it_respects_if_no_media_folder_is_present_in_project_root'],
            ['images-and-media.md', 'an unchanged file is not rewritten and keeps its modification time', 'tests/features/OwnedWritesTest.php::the_second_build_keeps_foreign_files_removes_stale_owned_files_and_rewrites_nothing_unchanged'],

            // markdown.md
            ['markdown.md', 'No `markdown:` key means CommonMark.', 'tests/unit/Parsers/CommonMarkContentParserTest.php::commonmark_is_the_default_markdown_parser'],
            ['markdown.md', '`markdown: parsedown` in `config.yml` switches the whole site back', 'tests/unit/Parsers/CommonMarkContentParserTest.php::config_can_choose_either_parser'],
            ['markdown.md', 'The HTML has no trailing newline.', 'tests/unit/Parsers/MarkdownFeaturesTest.php::strikethrough_needs_two_tildes_and_output_has_no_trailing_newline'],
            ['markdown.md', 'every link scheme is allowed', 'tests/unit/Parsers/MarkdownFeaturesTest.php::raw_html_and_every_link_scheme_pass_through'],
            ['markdown.md', 'attributes (`{.class #id}`), description lists', 'tests/unit/Parsers/MarkdownFeaturesTest.php::attributes_set_ids_and_classes'],
            ['markdown.md', 'tables (alignment as `style="text-align: …;"`)', 'tests/unit/Parsers/CommonMarkContentParserTest.php::it_renders_tables_with_parsedown_alignment_styles'],
            ['markdown.md', 'bare `http://` and `https://` URLs become links', 'tests/unit/Parsers/CommonMarkContentParserTest.php::it_links_bare_urls_like_parsedown'],
            ['markdown.md', 'quote blocks separated only by blank lines form one', 'tests/unit/Parsers/CommonMarkContentParserTest.php::it_merges_quotes_separated_by_blank_lines_into_one_blockquote'],
            ['markdown.md', 'an HTML block right after a list or quote (no blank line) stays inside it', 'tests/unit/Parsers/ParsedownCompatTest.php::html_right_after_a_list_stays_in_the_last_item'],
            ['markdown.md', 'Abbreviations `*[HTML]: Hyper Text`', 'tests/unit/Parsers/CommonMarkContentParserTest.php::markdown_extra_abbreviations_and_markdown_attribute_are_not_supported'],
            ['markdown.md', 'Footnote bodies render as HTML.', 'tests/unit/Parsers/CommonMarkContentParserTest.php::it_renders_footnote_bodies_as_html_not_escaped_text'],
            ['markdown.md', 'In CommonMark mode `***x***` nests as `<em><strong>`', 'tests/unit/Parsers/ParsedownCompatTest.php::known_differences_from_parsedown'],
            ['markdown.md', 'HTML blocks end at a blank line', 'tests/unit/Parsers/MarkdownFeaturesTest.php::markdown_directly_inside_an_html_block_stays_raw_until_a_blank_line'],
            ['markdown.md', 'Footnote numbers restart in every file', 'tests/unit/Parsers/CommonMarkContentParserTest.php::footnote_numbering_restarts_for_every_file'],

            // diagnostics.md
            ['diagnostics.md', '**never go into the HTML**', 'tests/features/BuildDiagnosticsTest.php::warnings_are_kept_out_of_the_html_and_summarised_per_template'],
            ['diagnostics.md', 'Identical messages (same severity, text and location) are merged', 'tests/features/BuildDiagnosticsTest.php::identical_warnings_are_merged_and_each_page_is_listed_once'],
            ['diagnostics.md', 'Engine/vendor deprecations collapse to one line; `-v` lists them.', 'tests/features/BuildDiagnosticsTest.php::engine_and_vendor_deprecations_collapse_to_one_line_unless_verbose'],
            ['diagnostics.md', 'A build with no diagnostics prints no summary.', 'tests/features/BuildDiagnosticsTest.php::a_clean_build_prints_no_summary'],
            ['diagnostics.md', 'Any **site** issue fails the build: exit code 1', 'tests/features/BuildDiagnosticsTest.php::strict_fails_on_a_site_warning_and_leaves_build_untouched'],
            ['diagnostics.md', 'Engine/vendor issues don\'t count.', 'tests/features/ImagePipelineBuildTest.php::without_gd_or_imagick_images_are_copied_with_an_engine_warning'],
            ['diagnostics.md', 'Builds in memory and prints `Dry run:', 'tests/features/BuildDiagnosticsTest.php::dry_run_prints_the_plan_and_diagnostics_and_writes_nothing'],
            ['diagnostics.md', 'each diagnostic is a `DiagnosticRaised` event', 'tests/features/BuildEventStreamTest.php::the_json_stream_is_ndjson_from_build_started_to_build_finished'],
            ['diagnostics.md', '**a failed build leaves `build/` exactly as it was**', 'tests/features/OwnedWritesTest.php::a_failure_mid_build_leaves_build_byte_identical'],
            ['diagnostics.md', 'A file it wrote before and no longer produces is deleted, unless someone changed it since.', 'tests/features/OwnedWritesTest.php::a_stale_file_someone_else_has_overwritten_is_kept'],
            ['diagnostics.md', 'No manifest (a fresh clone, Netlify) means nothing is deleted', 'tests/features/OwnedWritesTest.php::a_missing_or_broken_manifest_deletes_nothing'],
            ['diagnostics.md', '`--clean` once deletes leftovers by the old rule', 'tests/features/BuilderTest.php::clean_deletes_leftovers_by_the_old_extension_rule_once'],

            // upgrading.md
            ['upgrading.md', 'CommonMark is now the default', 'tests/unit/Parsers/CommonMarkContentParserTest.php::commonmark_is_the_default_markdown_parser'],
            ['upgrading.md', 'Warnings** no longer appear in pages', 'tests/features/BuildDiagnosticsTest.php::warnings_are_kept_out_of_the_html_and_summarised_per_template'],
            ['upgrading.md', 'A failed build leaves `build/` untouched.', 'tests/features/OwnedWritesTest.php::a_failure_mid_build_leaves_build_byte_identical'],
            ['upgrading.md', 'Images (without an `images:` key)', 'tests/features/ImagePipelineBuildTest.php::without_an_images_key_images_are_copied_as_before'],

            ['cli.md', 'An `images/` folder or a file is never a parent.', 'tests/unit/Makers/PageMakerTest.php::a_parent_is_a_page_folder_not_an_images_folder_or_a_file'],

            // agents.md
            ['agents.md', 'Elsewhere it refuses with `not-a-site` and exit code 1.', 'tests/features/AgentsInitTest.php::outside_a_site_it_refuses_and_writes_nothing'],
            ['agents.md', '**Existing files are kept.**', 'tests/features/AgentsInitTest.php::existing_files_are_kept_unless_forced_and_identical_ones_are_unchanged'],
            ['agents.md', 'A `config.yml` that doesn\'t parse still gets the files', 'tests/features/AgentsInitTest.php::a_site_whose_config_does_not_parse_still_gets_its_files'],
            ['agents.md', 'this site\'s URL scheme, templates and opt-ins read from `config.yml`', 'tests/features/AgentsInitTest.php::it_writes_the_agent_kit_with_a_summary_of_the_site'],
            ['agents.md', 'a skill that triggers on work on pages, posts, settings, templates and images', 'tests/features/AgentsInitTest.php::the_skill_has_frontmatter_that_triggers_on_site_work'],

            // troubleshooting.md
            ['troubleshooting.md', '`config.yml has no posts.templates.<key>`', "{$rules}::missing_post_templates_fail_with_one_message_naming_the_keys_needed"],
            ['troubleshooting.md', '`Unable to parse at line N (near "…")`', "{$rules}::imports_do_not_nest"],
        ];
    }

    #[Test]
    #[DataProvider('ledger')]
    public function each_documented_rule_is_covered(string $doc, string $rule, string $coveredBy)
    {
        $root = dirname(__DIR__, 3);

        $this->assertStringContainsString($rule, file_get_contents("{$root}/docs/{$doc}"), "docs/{$doc} no longer states this rule; update the ledger");

        if (strpos($coveredBy, 'fixture:') === 0) {
            $this->assertFileExists("{$root}/tests/fixtures/site/" . substr($coveredBy, strlen('fixture:')));

            return;
        }

        [$file, $method] = explode('::', $coveredBy);
        $this->assertFileExists("{$root}/{$file}");
        $this->assertMatchesRegularExpression('/function ' . preg_quote($method, '/') . '\(/', file_get_contents("{$root}/{$file}"), "{$coveredBy} does not exist");
    }

    #[Test]
    public function every_topic_doc_has_rules_examples_and_gotchas_in_that_order()
    {
        foreach (glob(dirname(__DIR__, 3) . '/docs/*.md') as $path) {
            if (in_array(basename($path), ['README.md', 'ROADMAP.md', 'protocol.md', 'cli.md', 'cli-json.md', 'vite.md', 'images.md'], true)) {
                continue;
            }

            $contents = file_get_contents($path);
            $rules = strpos($contents, "\n## Rules");
            $examples = strpos($contents, "\n## Example");
            $gotchas = strpos($contents, "\n## Gotchas");

            $this->assertNotFalse($rules, basename($path) . ' has no Rules section');
            $this->assertGreaterThan($rules, $examples, basename($path) . ': Examples must follow Rules');
            $this->assertGreaterThan($examples, $gotchas, basename($path) . ': Gotchas must follow Examples');
        }
    }
}
