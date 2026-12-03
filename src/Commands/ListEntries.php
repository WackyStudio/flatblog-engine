<?php
namespace WackyStudio\Flatblog\Commands;

use Illuminate\Support\Str;
use Symfony\Component\Console\Output\OutputInterface;
use WackyStudio\Flatblog\Cli\CliError;
use WackyStudio\Flatblog\Cli\Reply;
use WackyStudio\Flatblog\Cli\SiteIndex;

/**
 * `flatblog list`: pages, posts and categories, each as source → URL → output.
 */
class ListEntries
{
    public function __invoke(OutputInterface $output, SiteIndex $index, $pages = false, $posts = false, $category = null, $json = false)
    {
        $reply = new Reply($output, 'list', (bool) $json);

        return $reply->guard(function () use ($reply, $index, $output, $pages, $posts, $category) {
            $all = $index->index();
            $showPages = $pages || (!$posts && $category === null);
            $showPosts = $posts || $category !== null || !$pages;

            $list = [
                'pages' => $showPages ? $all['pages'] : [],
                'posts' => $showPosts ? $all['posts'] : [],
                'categories' => $showPosts ? $all['categories'] : [],
            ];

            if ($category !== null) {
                $matches = function ($name) use ($category) {
                    return strcasecmp($name, $category) === 0 || Str::slug($name) === Str::slug($category);
                };
                $list['posts'] = array_values(array_filter($list['posts'], fn ($post) => $matches($post['category'])));
                $list['categories'] = array_values(array_filter($list['categories'], fn ($cat) => $matches($cat['name'])));

                if ($list['categories'] === []) {
                    $names = array_column($all['categories'], 'name');
                    throw new CliError('unknown-category', "There is no category \"{$category}\".", $names === [] ? 'The site has no posts.' : 'Categories: ' . implode(', ', $names) . '.');
                }
            }

            if ($reply->isJson()) {
                $reply->document(true, $list);

                return 0;
            }

            foreach (['pages' => 'Pages', 'posts' => 'Posts', 'categories' => 'Categories'] as $key => $heading) {
                if ($list[$key] === [] && !($key === 'pages' ? $showPages : $showPosts)) {
                    continue;
                }

                $output->writeln("<info>{$heading}</info> (" . count($list[$key]) . ')');
                foreach ($list[$key] as $item) {
                    $source = $item['name'] ?? $item['source'];
                    $output->writeln('  ' . Reply::escape($source) . '  →  ' . Reply::escape($item['url']) . '  →  ' . Reply::escape($item['output']));
                }
            }

            return 0;
        });
    }
}
