# URLs and output files

Every page the engine renders is written as `build/<url>/index.html`, so URLs end in a slash. Folder names decide URLs; titles never do.

## Rules

### Pages

- `pages/<path>/settings.yml` is built to `build/<path>/index.html`, URL `/<path>/`. Nested folders give nested URLs: `pages/legal/privacy` → `/legal/privacy/`.
- The path is lowercased for `A`–`Z` only. Spaces, `æ ø å` and other non-ASCII letters stay as they are: `pages/About Us/Æble` → `build/about us/Æble/index.html`.
- The page named by `pages.frontpage` in `config.yml` is built to `build/index.html` (URL `/`) instead of its own path. It can be nested (`frontpage: site/start`).

### Posts

- `posts/<category>/<post>/settings.yml` is built to `/<prefix>/<category>/<post>/`, where `<prefix>` is `posts.prefix` and the folder path is slugified:
  - lowercase; `æ` → `ae`, `ø` → `oe`, `å` → `aa` (and other letters transliterated);
  - every run of other characters, spaces included, → `-`.
- Deeper folders are allowed: `posts/Big News/Sub/My Post` → `/blog/big-news/sub/my-post/`. The category is always the first folder.
- The category's display name is its folder name with the first letter capitalised (`news` → `News`, `æbler` → `Æbler`).

### Lists

| Output | URL | Template |
|---|---|---|
| Post index | `/<prefix>/` | `all-posts` |
| Index page *n* (n ≥ 2) | `/<prefix>/page/<n>/` | `all-posts` |
| One category | `/<prefix>/<category slug>/` | `single-category` |
| All categories | `/<prefix>/categories/` | `all-categories` |

- The index is paginated when there are more posts than `posts.paginate-lists-at`. Page 1 is always `/<prefix>/`; there is no `/page/1/`.
- Posts are sorted by `date`, newest first, on the index. Posts with the same date keep folder order.
- Category pages are not paginated.

### Other output

| Source | Output |
|---|---|
| `images/` in any entry | `build/images/<file>` (flattened), see [images-and-media.md](images-and-media.md) |
| `media/**` | `build/media/**`, same paths |
| all posts and pages | `build/sitemap.txt`, unless `skip-sitemap: true` |

`sitemap.txt` is plain text, one URL per line, without trailing slashes, in this order: every post, the post index, the category list, every page. The front page is `site-domain` itself. Category pages and index pages 2+ are not listed.

## Example

With `prefix: blog` and `frontpage: home`:

| Source | Output file |
|---|---|
| `pages/home/` | `build/index.html` |
| `pages/about/team/` | `build/about/team/index.html` |
| `posts/News/launch-day/` | `build/blog/news/launch-day/index.html` |
| `posts/Tutorials/Using Images/` | `build/blog/tutorials/using-images/index.html` |
| `posts/æbler og øl/høst/` | `build/blog/aebler-og-oel/hoest/index.html` |
| 8 posts, `paginate-lists-at: 3` | `build/blog/index.html`, `build/blog/page/2/index.html`, `build/blog/page/3/index.html` |

In templates, `$post->destination()` is `blog/news/launch-day` and `$post->categoryLink` is `blog/news`: prefix them with `/`. `flatblog list` shows every source → URL → file (see [cli.md](cli.md)).

## Gotchas

- Renaming a folder changes its URL. Search templates and Markdown for links to the old URL.
- A page folder with spaces or capitals gives a URL with spaces (`/about us/`). Use lowercase folder names with dashes for pages.
- `pages/` and `posts/` are removed anywhere in a path, not only at the start (`pages/old-pages/x` → `/old-x/`). Avoid folder names ending in `pages` or `posts`.
- Without `posts.prefix` single posts have no prefix but lists use `posts/` (see [config-yml.md](config-yml.md)).
- Two posts may share a URL when their paths slugify alike (`My Post` and `my-post`); the later one wins silently.
- The build writes only into `build/`, and only files it owns; see [diagnostics.md](diagnostics.md) for `--clean`.
