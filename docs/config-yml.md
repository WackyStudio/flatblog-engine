# `config.yml`

`config.yml` sits in the site root and holds site-wide settings. Every build needs it: without it the build stops with `Unable to read file from location: config.yml`.

## Rules

| Key | Required | Default | Meaning |
|---|---|---|---|
| `site-domain` | for the sitemap | none | Origin without a trailing slash, e.g. `https://example.com`. Only `sitemap.txt` uses it; templates can read it. |
| `skip-sitemap` | no | `false` | Exactly `true` (the YAML boolean) skips `build/sitemap.txt`. |
| `posts.prefix` | yes, in practice | see gotchas | First URL segment of every post, category and list page, e.g. `blog`. |
| `posts.templates.single` | yes | none | View for one post. |
| `posts.templates.all-posts` | yes | none | View for the post index and its pages. |
| `posts.templates.single-category` | yes | none | View for one category. |
| `posts.templates.all-categories` | yes | none | View for the list of categories. |
| `posts.paginate-lists-at` | no | one page | Posts per index page. The index is split into pages when there are more posts than this. |
| `pages.frontpage` | no | none | The page built as `/` (`build/index.html`). See [urls.md](urls.md). |
| `markdown` | no | `commonmark` | `commonmark` or `parsedown`. See [markdown.md](markdown.md). |
| `images` | no | off | Opt-in image pipeline. See [images.md](images.md). |
| `vite` | no | see vite.md | Paths for the `@vite` directive. See [vite.md](vite.md). |

- View names use dots for folders under `resources/views/`: `posts.single` is `resources/views/posts/single.blade.php`.
- The four post templates are required **even on a site without posts**: the post index and the category list are always built.
- Any other key is allowed. Templates read every key through `$config->get('dot.path')`, which returns `null` for a missing key. Sites commonly add `site-name` or `posts.disqus.shortname`.
- `pages.frontpage` is the page's path below `pages/`, `/` between folders (`home`, `site/start`). ASCII case doesn't matter: `Home` matches `pages/Home` and `pages/home`.
- YAML is parsed with the symfony/yaml 3.2 rule for repeated keys: the first value wins, unless it is empty (`null`).
- An unknown `markdown` value stops the build: `config.yml: unknown markdown parser "…"`.

## Example

```yaml
site-domain: 'https://example.com'
site-name: 'Example Studio'
posts:
  prefix: blog
  templates:
    single: posts.single
    all-posts: posts.all
    single-category: categories.single
    all-categories: categories.all
  paginate-lists-at: 10
pages:
  frontpage: home
```

In a template:

```blade
<title>@yield('title') | {{ $config->get('site-name') }}</title>
<link rel="canonical" href="{{ $config->get('site-domain') }}/{{ $post->destination() }}">
```

Opt-ins, each documented in its own file:

```yaml
markdown: parsedown        # keep the pre-CommonMark Markdown output byte for byte
images:
  widths: [480, 960]
  formats: [webp]
vite:
  manifest: build/manifest.json
```

## Gotchas

- **Missing `posts.paginate-lists-at`:** the post index (`/<prefix>/`) lists every post on one page. A value that is not a number of 1 or more does the same and raises a site warning; a fraction paginates by its whole part (`2.5` is 2).
- **Missing `posts.prefix`:** single posts get no prefix (`/news/hello/`), while the index, category pages and category list use `posts/` (`/posts/news/`). The sitemap lists the index and category list under `posts/` too. Always set a prefix. An empty `prefix: ''` puts the lists at the root, and the sitemap then lists `https://example.com/` and `https://example.com//categories`.
- **Missing `posts.templates`:** the build fails with one message naming the missing keys, e.g. `config.yml has no posts.templates.all-posts`. `single` and `single-category` are needed once there is a post.
- **`pages.frontpage` with non-ASCII capitals** (`Æbler` for `pages/æbler`) never matches, because only ASCII letters are lowercased. No page is built as `/` then, and the page keeps its own URL.
- `skip-sitemap: 'true'` (a quoted string) does not skip the sitemap.
- `site-domain` with a trailing slash gives `//` in every sitemap URL.
- Changing `config.yml` while `flatblog watch --stdio` runs restarts the process (see [protocol.md](protocol.md)).
