# Build diagnostics, `--strict`, `--dry-run` and safe writes

A build either finishes (exit code 0, `build/` updated) or fails (an exception, `build/` untouched). Problems that don't stop the build are reported as **diagnostics** after it.

## Rules

### What is collected

- PHP warnings, notices and deprecations raised while content is parsed or a template renders **never go into the HTML**. The page renders exactly as PHP would without the message (an undefined `{{ $x }}` prints nothing), and the message is collected.
- The engine adds its own warnings: an image dropped because of a name clash, a bad value under `images:` or in `posts.paginate-lists-at`, a missing Vite manifest or entry, missing image extensions.
- Identical messages (same severity, text and location) are merged into one row with a count `×N` and the pages it happened on (the first 3, then `+N more`).
- **Site** issues come from the site: a template (shown as its `resources/views/…` path, not the compiled file), content, images, `config.yml`. **Engine/vendor** issues come from the engine or `vendor/` code, or from the environment (a missing PHP extension).
- Site issues are listed in full. Engine/vendor deprecations collapse to one line; `-v` lists them.
- A build with no diagnostics prints no summary. **Diagnostics never change the exit code** of a plain build.

### Options

| Option | Effect |
|---|---|
| `--strict` | Any **site** issue fails the build: exit code 1, `Strict build failed: N site issue(s). build/ was not changed.` Engine/vendor issues don't count. |
| `--dry-run` | Builds in memory and prints `Dry run: would write N, delete N, leave N unchanged. Nothing was written.` plus the diagnostics. |
| `--json` | NDJSON events instead of text; each diagnostic is a `DiagnosticRaised` event. See [protocol.md](protocol.md). |
| `-v` | Also list engine/vendor deprecations. |

`flatblog check` validates without writing and prints structured diagnostics with a fix hint; see [cli.md](cli.md).

### Errors

- An exception (missing required key, bad reference, unknown template, YAML syntax) stops the build. The console prints `In <File>.php line N:` and the message; the exit code is non-zero.
- The whole site is built in memory first, so **a failed build leaves `build/` exactly as it was**.

### What a build writes

- Only files whose content changed are written; unchanged files keep their modification time.
- The engine remembers what it wrote in `temp/build-manifest.json`. A file it wrote before and no longer produces is deleted, unless someone changed it since.
- Files the engine never wrote are never deleted: Vite/Mix output, `robots.txt`, fonts, a hand-made `sitemap.xml`.
- No manifest (a fresh clone, Netlify) means nothing is deleted; the build only writes.
- `--clean` once deletes leftovers by the old rule: every file in `build/` that the build doesn't produce, except `js css eot svg ttf woff woff2 webmanifest`. That includes hand-placed `robots.txt`, `sitemap.xml`, `favicon.ico` and Vite's `manifest.json`: restore them and run `vite build` (or Mix) afterwards.

## Example

```
$ vendor/bin/flatblog build
Building...
Build finished · 7 files · 0.04 s

 ! 1 site warning (2 occurrences)

   Undefined variable $seo_description   ×2
     resources/views/page.blade.php
     /, about/
```

The fix is in the template: `{{ $seo_description ?? '' }}`, or add `seo_description:` to those pages' `settings.yml`.

## Gotchas

- Warnings that used to print into pages (`Warning: Undefined variable …` inside a `<meta>` tag) now appear only in the summary. Read it after every build.
- A fatal PHP error (a syntax error in a template, `break` outside a loop) is not a diagnostic: the build stops.
- The pages column shows page URLs (`about/`, `/` for the front page) for render problems, and entry folders (`pages/about`) for content problems.
- `temp/` can be deleted at any time. The next build recompiles templates and still writes only changed files, but it deletes nothing stale, because the manifest is gone.
