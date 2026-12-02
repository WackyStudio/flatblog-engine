<?php
namespace WackyStudio\Flatblog\Events;

/**
 * A template was rendered into a page, in memory. Whether the page reaches
 * build/ is told by FileWritten / FileUnchanged after the build succeeded.
 */
final class PageRendered implements BuildEvent
{
    /**
     * @param string $url      e.g. `/about/`; `/` for the front page.
     * @param string $path     Relative to build/, e.g. `about/index.html`.
     * @param string $template The Blade view, e.g. `page` or `posts.single`.
     */
    public function __construct(
        public readonly string $url,
        public readonly string $path,
        public readonly string $template
    ) {
    }

    /**
     * @param string $page The page argument TemplateRenderer gets: `about/`, or `/` for the front page.
     */
    public static function forPage(string $page, string $template): self
    {
        $page = trim($page, '/');

        return new self(
            $page === '' ? '/' : "/{$page}/",
            $page === '' ? 'index.html' : "{$page}/index.html",
            $template
        );
    }

    public function name(): string
    {
        return 'PageRendered';
    }

    public function payload(): array
    {
        return ['url' => $this->url, 'path' => $this->path, 'template' => $this->template];
    }
}
