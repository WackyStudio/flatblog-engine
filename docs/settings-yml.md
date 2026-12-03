# `settings.yml` for pages and posts

Every page and every post is a folder with a `settings.yml`. The folder's path decides the URL (see [urls.md](urls.md)); `settings.yml` decides the content.

## Rules

- A folder below `pages/` or `posts/`, at any depth, is an entry when it holds a `settings.yml`. Folders without one are skipped, but entries inside them are still found.
- Values may reference files (`file:`), folders (`dir:`) and other YAML files (`@import(...)`). See [references.md](references.md).
- An empty value (`key:`) becomes the empty string `''`, not `null`.
- Repeated keys follow symfony/yaml 3.2: the first value wins, unless it is empty.

### Pages (`pages/**/settings.yml`)

| Key | Required | Meaning |
|---|---|---|
| `template` | yes | View name under `resources/views/`, dots for folders: `page`, `pages.contact`. Missing: `Page is missing template`. |
| anything else | no | Becomes a template variable with the same name: `title:` is `$title`. |

- Nested keys stay arrays: `sidebar: {heading: …}` is `$sidebar['heading']`.
- `template` itself is not passed to the view. A key named `config` is replaced by `$config` (see [templates.md](templates.md)).

### Posts (`posts/<category>/<post>/settings.yml`)

All twelve keys below are required. A missing key (or `null`) stops the build with the message shown, followed by the post's settings file (`Post is missing alt: posts/News/launch/settings.yml`); an empty value passes.

| Key | Message when missing | Typical value |
|---|---|---|
| `title` | `Post is missing title` | `'Launch day'` |
| `summary` | `Post is missing summary` | one sentence for lists |
| `image` | `Post is missing image` | `/images/launch.png` |
| `thumbnail` | `Post is missing thumbnail` | `/images/launch-thumb.png` |
| `content` | `Post is missing content` | `file:content.md` |
| `alt` | `Post is missing alt` | alt text for `image` |
| `featured_post` | `Post is missing featured post` | `true` or `false` |
| `seo_title` | `Post is missing seo title` | |
| `seo_description` | `Post is missing seo description` | |
| `seo_keywords` | `Post is missing seo keywords` | `'a, b, c'` |
| `fb_url` | `Post is missing facebook url` | URL to share |
| `header_image` | `Post is missing header image` | `/images/launch.png` |

Optional:

| Key | Default | Meaning |
|---|---|---|
| `date` | the `settings.yml` file's modification time | A **quoted** date or date-time: `'2024-03-01'`, `'2024-03-01 14:30'`. Sorts lists, newest first. |
| `related` | `[]` | A list of post **folder names** (any category). Each becomes that post, or `null` when no folder has that exact name. |

- Only these 14 keys reach the template, as properties of `$post`. **Any other key in a post's `settings.yml` is dropped.** Put extra data in a page, or in `config.yml`.
- `$post` also has `category`, `categoryLink`, `slugTitle`, `relations` and `destination()`; see [templates.md](templates.md).
- `flatblog create:post` writes all twelve required keys with placeholder values, so a new post builds as it is.

## Examples

```yaml
# pages/about/settings.yml
template: page
title: About us
content: file:about.md
sidebar:
  heading: Downloads
  body: file:sidebar.md
@import(meta.yml)
```

```yaml
# posts/News/launch-day/settings.yml
title: 'Launch day'
summary: 'We opened the doors.'
image: /images/launch.png
thumbnail: /images/thumb-launch-day.png
alt: 'The shop on opening day'
content: file:content.md
date: '2021-03-01'
featured_post: true
related:
  - first-steps
seo_title: 'Launch day | Example'
seo_description: 'How launch day went'
seo_keywords: 'launch, news'
fb_url: 'https://example.com/blog/news/launch-day'
header_image: /images/launch.png
```

## Gotchas

- **Unquoted dates fail.** `date: 2021-03-01` is parsed by YAML as a number and stops the build with `Invalid date given in settings file for posts/News/launch-day`. Write `date: '2021-03-01'`.
- **Without `date:` a fresh git clone (Netlify) dates every post by checkout time**, because git does not keep file times. Always set `date:`.
- `related:` must be a list. A single string stops the build: `Invalid relations array given in settings file for …`.
- `related:` matches the exact folder name (`first-steps`), not the title and not a slug. A miss gives `null`; templates should check `@if($related)`.
- Post exceptions other than dates do not name the post. Run `flatblog check` (see [cli.md](cli.md)), or compare the message with the table above.
- Any value that contains the text `file:` or `dir:`, even inside a sentence, is treated as a reference. See [references.md](references.md).
