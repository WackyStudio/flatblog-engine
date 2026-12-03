# Images

Every file in an entity's `images/` folder (`posts/<category>/<post>/images/`, `pages/<page>/images/`) is copied to `build/images/`. An `images:` key in `config.yml` opts a site into the image pipeline. Without the key, nothing changes.

## Rules

- **No `images:` key** (every existing site): images are copied as before.
  - Only `jpg png gif bmp svg webp` are copied, and the extension is case-sensitive (`.JPG` and `.jpeg` are skipped).
  - Everything is flattened to `build/images/<name>`. When two images share a name, the first in listing order wins: posts before pages, then by path, case-insensitively.
  - A dropped image whose **file size differs** from the winner raises a site warning (`image not copied: …`). Copies of the same size are dropped silently: they are almost always identical, and comparing sizes keeps builds fast. The output is unchanged; only `--strict` fails on the warning.
- **Any `images:` key**, even an empty one (`images: {}` or `images: true`; `images: false` is the same as no key):
  - Extensions are matched case-insensitively, and `jpeg` and `avif` are copied too.
  - Originals are always copied byte for byte, so existing `/images/<name>` URLs keep working (in nested mode they move; see below).
- New behaviour is opt-in. Every key is optional.

| Key | Default | Meaning |
|---|---|---|
| `nested` | `false` | `true` writes each image to `images/<entity folder>/<name>`, e.g. `posts/News/launch/images/hero.jpg` → `build/images/posts/News/launch/hero.jpg`. No image is ever dropped. Flat `/images/<name>` URLs stop working, so update templates and settings first. |
| `widths` | `[]` | Resized copies, e.g. `[480, 960, 1600]`. An image is never enlarged: widths at or above its own width are skipped. |
| `formats` | `[]` | Extra encodings: `webp`, `avif`. Each is made at every width that applies, plus the image's full size. |
| `quality` | `80` | 1–100, for JPEG, WebP and AVIF. PNG is lossless. |
| `driver` | `auto` | `auto` (Imagick if loaded, else GD), `gd` or `imagick`. |

```yaml
images:
  widths: [480, 960, 1600]
  formats: [webp, avif]
```

### Variants

- Only `jpg`, `jpeg`, `png`, `webp` and `avif` images get variants. `gif` (often animated), `bmp` and `svg` are only copied.
- A variant sits next to its original:
  - A resize in the image's own format is `<name>-<width>w.<ext>`, keeping the extension exactly: `hero-480w.jpg`, `Logo-480w.PNG`.
  - Another format keeps the original extension in front of its own: `hero-480w.jpg.webp`, and `hero.jpg.webp` at full size. So `hero.jpg` and a hand-made `hero.webp` beside it never claim the same file.
  - `hero.jpg` (1600 px wide) with the example above gives `hero-480w.jpg`, `hero-960w.jpg`, `hero-480w.jpg.webp`, `hero-960w.jpg.webp`, `hero.jpg.webp` and the matching `.avif` files.
- Widths are measured after EXIF orientation, and JPEG photos are turned upright. That needs `ext-exif`. Without it, a JPEG that carries EXIF data is copied without variants, with an engine warning, rather than risk a sideways variant.
- Imagick keeps the colour profile and strips other metadata. GD drops colour profiles, so non-sRGB photos can shift slightly. Imagick is preferred for that reason.
- A variant never replaces a real image: if `hero-480w.jpg` exists as a source file, that variant is skipped with a site warning.

### Templates

With `images:` set, templates get `$flatblogImages`. Its `srcset($image, $format = null)` returns a `srcset` value:

```blade
<picture>
  <source type="image/avif" srcset="{{ $flatblogImages->srcset('/images/hero.jpg', 'avif') }}">
  <source type="image/webp" srcset="{{ $flatblogImages->srcset('/images/hero.jpg', 'webp') }}">
  <img src="/images/hero.jpg" srcset="{{ $flatblogImages->srcset('/images/hero.jpg') }}" sizes="(min-width: 60rem) 50vw, 100vw" alt="">
</picture>
```

- `$image` is a build URL (`/images/hero.jpg`, or `/images/posts/News/launch/hero.jpg` in nested mode) or a `file:` reference from `settings.yml`.
- Without `$format` you get the image's own format: its resized copies plus the original, e.g. `/images/hero-480w.jpg 480w, /images/hero-960w.jpg 960w, /images/hero.jpg 1600w`. With `webp`: `/images/hero-480w.jpg.webp 480w, …, /images/hero.jpg.webp 1600w`.
- With `webp` or `avif` you get that format's copies, or `''` when there are none. Browsers skip a `<source>` with an empty `srcset`.
- URLs are percent-encoded, so spaces and commas in names are safe.
- An image with no variants (an SVG, or one that failed) gives its plain URL.
- An unknown image gives its URL back (or `''` with a format) plus a site warning.
- `$flatblogImages` is shared view data, so a page setting with the same name wins. It does not exist without `images:`. Use `isset($flatblogImages)` in a template shared by several sites.

## Cache

- Variants are made once and kept in `temp/images/<xx>/<key>.<ext>`.
  - The key is a hash of the source's content (xxh128), the width, the format, the quality, the driver with its library and PHP versions, and a pipeline version.
  - Change any of these and the result is a new entry. Stale entries are never served.
- A build that finds every entry processes nothing. The build writer then compares hashes and writes nothing to `build/` either.
- `temp/images/index.json` lists the entries the last build used. The next build deletes the entries the previous one used and this one does not. The cache therefore holds about one build's worth.
- `temp/images/` is safe to delete at any time. The next build makes everything again.
- In `flatblog watch --stdio`, editing one image reprocesses only that image. Only the files whose bytes changed are written.

## When something is missing

The build never fails because of an image. The original is always copied.

| Situation | Warning (origin) | Result |
|---|---|---|
| Neither GD nor Imagick (or the chosen `driver`) is loaded | `images: widths and formats need …` (engine) | no variants |
| The driver cannot write a format (GD without AVIF) | `gd cannot write avif: …` (engine) | that format is skipped |
| The driver cannot read a format | `… cannot read avif: …` (engine) | those images get no variants |
| An image cannot be measured or decoded | `could not … so it is copied without variants` (site) | that image gets no variants |
| GD and an image too large for `memory_limit` | `… is too large for memory_limit …` (site) | that image gets no variants (no fatal error) |
| No `ext-exif` and a JPEG with EXIF data | `PHP has no exif extension: …` (engine) | that JPEG gets no variants |
| A bad value in `images:` | e.g. `images.quality must be …` (site) | the default is used |

Engine warnings (a missing extension or codec) do not fail `--strict`; site warnings do. Every warning reaches `--json` as a `DiagnosticRaised` event (see [protocol.md](protocol.md)).

## Gotchas

- `.JPG`, `.jpeg` and `.avif` files that were skipped before are copied as soon as `images:` is added. One corpus site has three `.jpeg` files that its templates never needed.
- `nested: true` changes every image URL. Templates that hard-code `/images/<name>` must change with it.
- Netlify and other CI builds start without `temp/`, so they make every variant again. That is slow with AVIF. Persist `temp/images/` between builds, or use `webp` only.
- Extensions are suggestions, not requirements: `composer.json` lists `ext-gd`, `ext-imagick` and `ext-exif` under `suggest`.
- Cache entries are written under a temporary name and then moved, so stopping a long first build never leaves a broken entry.
