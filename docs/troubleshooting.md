# Troubleshooting

Find the message or the symptom, then the cause. A failed build never changes `build/`; fix the cause and build again. `flatblog check` reports every problem it finds with its file (see [cli.md](cli.md)).

## Rules

- Build errors print as `In <File>.php line N:` followed by the message. The engine file name is not the problem; the message is.
- Post errors other than dates don't name the post. Search the posts for the missing key, or run `flatblog check`.
- Warnings don't fail a build: read the summary after it (see [diagnostics.md](diagnostics.md)).

## Examples

### Error messages

| Message | Cause | Fix |
|---|---|---|
| `Unable to read file from location: config.yml` | Not run in the site root, or no `config.yml` | `cd` to the folder with `config.yml` |
| `Page is missing template` | A page's `settings.yml` has no `template:` | Add `template: <view>` |
| `Post is missing <key>: <post>/settings.yml` | A required post key is missing or `null` in that file | Add it; list in [settings-yml.md](settings-yml.md) |
| `Invalid date given in settings file for <post>` | `date:` unquoted or not a date | `date: '2024-03-01'` |
| `Invalid relations array given in settings file for <post>` | `related:` is not a list | `related:` then `  - folder-name` |
| `Could not find <x> file referenced in settings for <entry>` | Wrong `file:` path, or text that contains `file:` | Fix the path; reword text (see [references.md](references.md)) |
| `Could not find <x> directory referenced in settings for <entry>` | `dir:` folder missing or empty, or text containing `dir:` | Create it with a file, fix the path, or reword |
| a bare path, e.g. `pages/about/meta.yml` | `@import(...)` names a file that doesn't exist (also inside a `#` comment) | Fix or remove the import |
| `Unable to parse at line N (near "…")` | YAML syntax: a value starting with `@`, `:` or `#`, a tab, bad indentation, or a nested `@import` | Quote the value; use spaces; one level of imports |
| `View [x] not found.` | A `template:`, `@include` or `@extends` names a view that doesn't exist | Check `resources/views/` and dots for folders |
| `config.yml has no posts.templates.<key>` | `posts.templates` (or one key of it) missing in `config.yml` | Add all four templates ([config-yml.md](config-yml.md)) |
| `config.yml: unknown markdown parser "…"` | Bad `markdown:` value | `commonmark` or `parsedown` |
| `Call to undefined function app()` | `@lang`, `@can`, `@choice` or `@inject` in a template | Plain PHP instead ([templates.md](templates.md)) |
| `syntax error, unexpected end of file` (in a view) | Unclosed `@if`/`@foreach`/`@section`, or `@empty(...)` outside `@forelse` | Close the block; use `@if(empty(...))` |

### Symptoms

| Symptom | Cause | Fix |
|---|---|---|
| `/blog/` lists every post on one page | No `posts.paginate-lists-at`, or not a whole number of 1 or more | Set it, e.g. `10` |
| Posts at `/news/x/` but lists at `/posts/` | No `posts.prefix` | Set it |
| The front page is missing | `pages.frontpage` doesn't match a page path (only ASCII case is ignored) | `frontpage: home` |
| A page's URL has spaces or capitals | Page folders are only lowercased (ASCII) | Rename the folder |
| An image is missing in `build/images/` | `.JPG`/`.jpeg`/`.avif` (skipped by default) or a name clash | Rename, or opt into `images:` ([images-and-media.md](images-and-media.md)) |
| A post shows another post's image | Two entries have an image with the same name | Unique names, or `images: {nested: true}` |
| A related post doesn't show | `related:` names a title or slug, not the folder | Use the exact folder name |
| A custom key in a post is empty in the template | Posts pass only their 14 known keys | Move it to a page or `config.yml` |
| A category page lists posts in the wrong order | Category pages keep folder order | Sort in the template ([templates.md](templates.md)) |
| `{{ $x or 'y' }}` prints `1` | 5.2 echo defaults are gone | `{{ $x ?? 'y' }}` |
| Old files stay in `build/` after upgrading | The new engine only deletes files it wrote itself | Delete them by hand, or `build --clean` once (it also deletes `robots.txt`, `sitemap.xml` and Vite's manifest: [diagnostics.md](diagnostics.md)) |
| Post dates changed after a deploy | No `date:`; a clone has new file times | Set `date:` on every post |
| Markdown HTML differs after upgrading | CommonMark is the default now | Check it, or `markdown: parsedown` ([markdown.md](markdown.md)) |
| `localhost` Vite URLs in `build/` | Never from `flatblog build`; only `--vite=dev` with a hot file | Rebuild without `--vite=dev` ([vite.md](vite.md)) |
| `Warning: …` text in live pages | The site still runs the old engine on PHP 8 | See [upgrading.md](upgrading.md) |

## Gotchas

- Fix the first error first: the build stops at the first exception, so later problems only show up on the next run.
- When a build behaves oddly after changing engine versions, delete `temp/` (compiled templates, caches) and build again.
