# Images and media

Two kinds of files are copied into `build/` as they are: images from each entry's `images/` folder, and everything in `media/`. The opt-in image pipeline (resizing, WebP/AVIF, nested paths) has its own file: [images.md](images.md).

## Rules

### `images/` folders

- Every page and post may have an `images/` folder next to its `settings.yml`: `posts/News/launch-day/images/launch.png`.
- Without an `images:` key in `config.yml` (the default):
  - all images are copied **flat** to `build/images/<file name>`, URL `/images/<file name>`;
  - only `jpg png gif bmp svg webp` are copied, and the extension is case-sensitive: `.JPG`, `.jpeg` and `.avif` are skipped, as are non-images;
  - subfolders of `images/` are not copied;
  - two images with the same file name: the first in listing order wins (posts before pages, then by path, case-insensitively). A dropped image whose file size differs raises a site warning `image not copied: …`; copies of the same size are dropped silently.
- Any `images:` key changes these rules (case-insensitive extensions, `jpeg` and `avif` too, optional nested paths and variants). See [images.md](images.md).
- Settings refer to images by their build URL, e.g. `image: /images/launch.png`. `file:` references do not copy anything.

### `media/`

- Everything below `media/` in the site root is copied to `build/media/`, subfolders included, with the same paths and names: `media/docs/price list.pdf` → `/media/docs/price list.pdf`.
- Any file type is copied. No `media/` folder is fine.

### Writing to `build/`

- Copies are compared by content: an unchanged file is not rewritten and keeps its modification time.
- A file the engine copied in an earlier build and no longer produces is deleted from `build/`. Files the engine never wrote (Vite or Mix output, `robots.txt`, fonts) are never touched. See [diagnostics.md](diagnostics.md).

## Examples

```
posts/News/launch-day/
  settings.yml          image: /images/launch.png
  content.md            ![The shop](/images/launch-interior.jpg)
  images/
    launch.png          → build/images/launch.png
    launch-interior.jpg → build/images/launch-interior.jpg
media/
  logo.svg              → build/media/logo.svg
  docs/terms.pdf        → build/media/docs/terms.pdf
```

```blade
<img src="{{ $post->image }}" alt="{{ $post->alt }}">
<a href="/media/docs/terms.pdf">Terms</a>
```

To add images to an entry, copy them into its `images/` folder and reference `/images/<name>`. `flatblog add:images` does both (see [cli.md](cli.md)).

## Gotchas

- **Image names are global.** Two entries with `images/hero.jpg` share one `/images/hero.jpg`; one of them shows the other's picture. Prefix names with the entry (`launch-hero.jpg`), or use `images: {nested: true}`.
- A `.JPG` or `.jpeg` file is missing from `build/` by default. Rename it to `.jpg`, or add `images:` to `config.yml`.
- `media/` is for downloads and assets linked by URL; Markdown files there are copied, not rendered.
- Adding `images:` later can add files to `build/` (skipped `.JPG`, `.jpeg`, `.avif`). Check `build/` after enabling it.
