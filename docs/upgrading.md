# Upgrading a site from 0.x to 2.0

Sites on any 0.x engine (`0.0.x` to `0.2.3`, or `dev-master`) move in one step. The site format is unchanged; what changes is the PHP version, the default Markdown parser and how `build/` is written. Migrate a site when it next needs work.

## Rules

- **PHP 8.3 or newer** is required, locally and on the build server. On Netlify, set `PHP_VERSION = "8.3"` (the newest Netlify offers).
- **Never set `PHP_VERSION` to 8.x on a site that still runs the old engine.** Under PHP 8 the old engine prints PHP warnings into the HTML (for example inside `<meta name="description">`). Change the engine and `PHP_VERSION` in the same commit.
- **Markdown:** CommonMark is now the default. The HTML is equivalent for every known site, not byte-identical. `markdown: parsedown` in `config.yml` keeps the old output byte for byte (see [markdown.md](markdown.md)).
- **Warnings** no longer appear in pages; they are listed after the build (see [diagnostics.md](diagnostics.md)).
- **Fixed misbuilds** (no known site is affected): without `posts.paginate-lists-at` the post index is now built; a `pages.frontpage` with capitals (`Home`) now builds `/`; without `posts.prefix` the sitemap lists the index and categories under `posts/`; `{{ $x or 'default' }}` prints the default again (see [config-yml.md](config-yml.md)).
- **`build/` is no longer wiped.** The engine writes only changed files and deletes only files it wrote itself. A failed build leaves `build/` untouched.

### Stays identical

- `config.yml` and `settings.yml` keys, `file:`, `dir:`, `@import(...)`, the folder layout and every URL.
- Blade templates (Blade 5.2 behaviour, see [templates.md](templates.md)), including templates with plain PHP.
- Images (without an `images:` key), `media/`, `sitemap.txt`.

### New, all opt-in

| Feature | How | Doc |
|---|---|---|
| Image resizing, WebP/AVIF, nested paths | `images:` in `config.yml` | [images.md](images.md) |
| Vite asset tags | `@vite([...])` in a template | [vite.md](vite.md) |
| Vite dev server with rebuild on save | npm `vite-plugin-flatblog` (runs `flatblog watch --stdio`) | [vite.md](vite.md) |
| Fail on site warnings | `flatblog build --strict` | [diagnostics.md](diagnostics.md) |
| Agent instructions for the site | `flatblog agents:init` | [agents.md](agents.md) |
| Checks, listings, safe create/delete | `flatblog check`, `list`, `delete`, … | [cli.md](cli.md) |

## Example: upgrading a site step by step

1. Keep a copy of the current output: `cp -R build /tmp/build-before`.
2. Update the engine with PHP 8.3+ on the path: `composer require wackystudio/flatblog-engine:^2.0`.
3. Build: `vendor/bin/flatblog build`. Read the warning summary; fix what it lists, or note it.
4. Compare: `diff -r /tmp/build-before build`. Expect Markdown differences only (whitespace, entity spelling, footnotes), plus the warnings that used to sit in pages. If a difference matters, set `markdown: parsedown`.
5. Optional, local only: the new engine never deletes files it didn't write, so leftovers from old builds stay. `vendor/bin/flatblog build --clean` deletes once every file in `build/` that the build doesn't produce, except `js css eot svg ttf woff woff2 webmanifest`. That includes a committed `robots.txt`, `sitemap.xml`, `favicon.ico` and Vite's `manifest.json`, so restore those afterwards (`git checkout -- build/robots.txt`, `npm run build`), or delete leftovers by hand instead.
6. Netlify: set `PHP_VERSION = "8.3"` in `netlify.toml` under `[build.environment]` (or in the UI), in the same commit as step 2.
7. Build scripts: copies made after the build only because the engine deleted the files (`flatblog build && cp ./sitemap.xml ./build/ && cp ./robots.txt ./build/`) are no longer needed when those files are committed in `build/`. Sites that don't commit `build/` keep the copies; the order of `flatblog build` and Mix/Vite no longer matters.
8. Optional: replace a hand-written `getenv('VITE_PRODUCTION')` / `localhost:5173` block with `@vite([...])` (see [vite.md](vite.md)), and run `vendor/bin/flatblog agents:init` so coding agents know the site (see [agents.md](agents.md)).

```toml
# netlify.toml
[build.environment]
  PHP_VERSION = "8.3"
```

## Gotchas

- `composer require` fails with a platform error on PHP 7.x. Check `php -v` first.
- Posts without `date:` take the file time, which a fresh clone resets. Add `date:` before comparing output.
- Sites that pinned `markdown: parsedown` can switch later: remove the key and compare `build/` again.
- No need to delete `temp/`: the new engine compiles templates into its own folder (`temp/views-…`).
