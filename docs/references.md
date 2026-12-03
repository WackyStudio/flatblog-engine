# References in `settings.yml`: `file:`, `dir:` and `@import(...)`

A `settings.yml` can pull in content from files next to it. Paths are relative to the entry's folder (the folder that holds `settings.yml`). References work only in `settings.yml`, never in `config.yml`.

## Rules

Processing order: `@import` (text) → YAML → `file:` → `dir:` → Markdown.

### `file:<path>`

- A value that contains `file:` is a file reference. Everything after the first `file:` is the path, without surrounding spaces: `file:content.md`, `file:texts/intro.md`. A quoted `'file: content.md'` is the same; the same goes for `dir:`.
- The file at exactly `<entry folder>/<path>` is used. If there is none, the first file anywhere below the entry folder whose path *contains* `<path>` is used (listing order: by path, case-insensitive). That can be a file in a nested child entry.
- Not found: `Could not find <path> file referenced in settings for <entry folder>`.
- A `.md` file becomes its HTML (see [markdown.md](markdown.md)), a string. Print it with `{!! !!}`.
- Any other file becomes a `File` object: `getPath()` (site-relative source path), `getBasename()` (`brochure.pdf`), `getFilename()` (`brochure`), `getExtension()`, `getSize()` (bytes) and `getTimestamp()` (a Carbon date).
- A reference does not copy anything to `build/`. Only `images/` folders and `media/` are copied (see [images-and-media.md](images-and-media.md)).
- References work at any depth: in nested mappings and in lists.

### `dir:<folder>`

- A value that contains `dir:` becomes an array of the files directly in `<entry folder>/<folder>`. Subfolders are ignored.
- Keys are file names without the extension. Values follow the `file:` rules: HTML for `.md`, a `File` otherwise.
- Two files with the same name and different extensions share a key; the one later in listing order (alphabetical, case-insensitive) wins.
- An empty or missing folder: `Could not find <folder> directory referenced in settings for <entry folder>`.

### `@import(<file>)`

- Before YAML is parsed, every `@import(<file>)` is replaced by the raw text of `<entry folder>/<file>`. Case is ignored (`@IMPORT(` works).
- The imported text is pasted as it is. It is not re-indented, so put `@import` at the start of a line to add top-level keys.
- Imports don't nest: an `@import` inside an imported file stays text, and YAML then fails (`Unable to parse … near "@import(…)"`).
- A key both in the file and in the import: the first one in the combined text wins (unless it is empty).
- Not found: the build stops with the missing path as the message, e.g. `pages/about/meta.yml`.

## Examples

```yaml
# pages/about/settings.yml
template: page
title: About us
content: file:about.md          # $content is HTML
@import(meta.yml)               # adds meta: {description: …, keywords: […]}
sidebar:
  body: file:sidebar.md         # $sidebar['body'] is HTML
  download: file:brochure.txt   # $sidebar['download'] is a File
```

```yaml
# pages/about/team/settings.yml
template: page
title: The team
gallery: dir:images             # ['a' => File, 'b' => File, 'caption' => '<p>…</p>']
```

```blade
<a href="/media/{{ $sidebar['download']->getBasename() }}">
  {{ $sidebar['download']->getFilename() }} ({{ $sidebar['download']->getSize() }} bytes)
</a>
@foreach($gallery as $name => $item)
  @if(is_string($item)) {!! $item !!} @else <img src="/images/{{ $item->getBasename() }}"> @endif
@endforeach
```

`dir:images` lists the entry's own `images/` folder, which the build copies to `/images/`, so the `<img>` URLs work. The download link works only if the site also keeps the file in `media/`.

## Gotchas

- **Any text containing `file:` or `dir:` is a reference**, even in a sentence: `note: 'See our profile: here'` fails with `Could not find here file …`. Reword it, or move the text into a Markdown file.
- `@import` runs inside YAML comments too: `# @import(old.yml)` still imports, and fails when the file is gone.
- `@import(a.yml) and @import(b.yml)` on one line is read as one import of `a.yml) and @import(b.yml`. Use one import per line.
- An indented `@import` indents only the first imported line: `nested:` followed by `  @import(part.yml)` puts the first key under `nested` and the rest at the top level.
- The partial-path fallback of `file:` can pick a child entry's file with a similar name. Prefer unique file names, or full paths below the entry folder.
- `dir:` keys are file names, so `photo.jpg` and `photo.png` collide. Give every file a unique name.
