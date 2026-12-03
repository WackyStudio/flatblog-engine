# Modernization roadmap (2026–2027)

The goal is to bring flatblog-engine into 2027 as a **pure-PHP** engine. That means current dependencies, a cleaner architecture, measured performance, and better file and image handling, all without changing what existing sites produce.

The rules every wave must follow are in [AGENTS.md](../AGENTS.md) (`CLAUDE.md` imports it).

## Decisions

| Decision | Why |
|---|---|
| Stay pure PHP, no Laravel framework | The Aug 2025 Laravel-package branch (`upgrade-php84`, `upgraded-optimizations`) is abandoned as a direction. Branches stay until Thomas removes them. |
| Modernize in PHP, no Rust rewrite | Blade templates in every site are the lock-in. The bottlenecks are architectural (content is parsed 3×, nothing is cached), not the language. Laravel Rust (Dec 2026) is a web framework without Blade or static site generation. |
| Move to CommonMark (`league/commonmark` 2.x) | It is maintained and spec-compliant. This is a behaviour wave because some output will differ. |
| Parallelism through amphp/parallel, behind a `TaskRunner` interface | Parallelism must stay optional. A sequential runner is the default. The spike showed ~3.2× on 8 cores for CPU-bound jobs. |
| PHP: minimum 8.4, tested on 8.4, 8.5 and 8.6; Netlify sites use `PHP_VERSION=8.5` | PHP 8.4 has security support until Dec 2028. 8.6 (Nov 2026) must run without deprecations from day one. Code uses only syntax that works on 8.4, so no `\|>` or `clone with`. 8.5 is the primary benchmark target until the dependencies officially support 8.6. |
| Engine stays PHP; the Vite plugin is TypeScript | Every site's templates are Blade with arbitrary PHP inside (`@php`, `date()`, `getenv()`, `json_decode(file_get_contents(…))`). A TypeScript engine could not run them unchanged, and byte-identical output would also mean re-implementing ParsedownExtra, Slugify and Symfony YAML quirks. The plugin gets native Vite integration through `flatblog watch --stdio` and NDJSON events. |
| Blaze (`livewire/blaze`) postponed | It only compiles anonymous `<x-…>` components, and no site uses them. It also needs pieces of `laravel/framework`. Revisit if templates move to components. |

## Open decisions (Thomas)

- **Netlify extensions.** Sites build on Netlify, which offers PHP 7.4–8.5 through the `PHP_VERSION` env var. Thomas confirmed this; Netlify's public docs (Oct 2026) list only up to 8.3. Before the rollout, capture `php -v && php -m` from a Netlify build log. Until then, the engine requires no extension beyond what PHP itself bundles. `intl` has been missing there before, which is why `cocur/slugify` replaced the intl-based slugger in 0.0.6.
- **Expected CommonMark diff.** Decided: CommonMark becomes the default from the next major release (Wave 5b). Every corpus site renders identical or equivalent after HTML normalization.
- **Image URL scheme.** Nested paths would avoid collisions, but they change URLs, so the change has to be opt-in.

## Golden master

Everything lives **outside the repo** in `~/flatblog-golden/`. The repo is public, so client content and site names never go in it.

- **`corpus.txt`:** the paths of the real sites. There are four production sites, chosen because they build on 0.2.3.
- **Frozen inputs:** `snapshots/<site>/`. Each site's source is copied **once**, including its current `build/` assets. mtimes are preserved (`rsync -a`), because a post with no `date:` falls back to its `settings.yml` mtime. Every build runs from a fresh copy of the snapshot, never from the live site repo.
- **Baseline:** `baseline-0.2.3/<site>/`. It is the output of engine `0.2.3` (= `3953a08`, `master`) on PHP 7.4, stored with a sha256 manifest. It is never edited.
- **Rolling reference:**
  - When a wave whose diff was approved (Wave 2, 6, …) has merged, the orchestrator builds `modernize` on `php85` and stores it read-only as `reference-<wave>/`.
  - Later waves compare against the **latest reference**, not the original baseline. Each reference records its predecessor and the approved diff that separates them, so the chain back to 0.2.3 stays auditable.
- **Drift check:** the harness can rebuild 0.2.3 on php74 next to the candidate. If the fresh build doesn't match the stored manifest, the environment has drifted (clock, PHP build), not the engine. Templates that use the clock, such as a `date('y')` footer, show up here.
- **Fixture site:** a synthetic fixture committed in the repo. Every post sets an explicit `date:`, because git doesn't keep mtimes.
- **Measurements:** wall time and peak memory per site and per run. Waves 7 and 8 are gated on these numbers.

## Known output-affecting bugs

**Refactor waves must keep these bugs. Behaviour waves may fix them.**

- `PostsBuilder::buildSingleCategories` throws away the `sortByDesc` result.
- `categories` is passed only to pagination page 1.
- `ImageFolderBuilder` flattens output to `build/images/{basename}` and skips duplicate names. Kept by default. Since Wave 7 a dropped duplicate of a different file size raises a warning (output unchanged), and `images: {nested: true}` keeps both copies.
- The image extensions are case-sensitive and leave out `jpeg` and `avif`. Kept by default, because one corpus site has 3 `.jpeg` files that would be added. Any `images:` key fixes this (Wave 7).
- `PostEntityFactory` and `PageEntityFactory` use `str_replace('posts/'|'pages/', …)` anywhere in a path.
- `ucfirst` and `strtolower` are not multibyte-safe (æ, ø, å).
- `SettingsReferencesHandler`'s `file:` resolution takes the first `str_contains` match, which can be a nested child's file. Any string containing `file:` or `dir:` triggers it.
- `MediaFolderBuilder` is not recursive.
- `BuildFileWriter::removeBuildFiles` deletes in place, so a failed build leaves a broken `build/`. Stale assets with kept extensions are never removed. Fixed in Wave 6: staged, owned writes.
- `PostMaker` writes only 5 of the 12 required keys, so a new post won't build. Fixed in Wave 6; Wave 9's `create:post` also fills them with valid placeholders.
- `PostEntityFactory.php:81` does not slugify category links. A post in `æbler og øl` links to `/blog/æbler og øl`, but the category page is written to `/blog/aebler-og-oel`, so the link is dead. Found in Wave 0, fixed in Wave 6 (`handleCategoryLink()`, covered by `PathFixesTest`).
- `MarkdownContentParser` (ParsedownExtra) HTML-escapes footnote bodies (`&lt;p&gt;…`). Fixed by CommonMark (Wave 5, default from Wave 5b); `markdown: parsedown` keeps it. Found in Wave 0.
- Fixed in the pre-release bug pass (no corpus site's output changes; each has a test):
  - Without `posts.paginate-lists-at` the post index vanished (`chunk(null)`). Now one unpaginated index; a value that can't paginate does the same with a site warning.
  - Without `posts.templates`, raw PHP warnings and then `View [] not found`. Now one `PostTemplatesMissingException` naming the missing keys.
  - `Post is missing <key>` didn't name the post, and the classes didn't match the keys. The message now ends with `<post>/settings.yml`; the four classes share a `PostIsMissingSettingException` base.
  - `'file: x'` (and `dir:`) looked for ` x`. The path is trimmed.
  - `pages.frontpage` was compared case-sensitively with the lowercased destination. Now lowercased the same way (ASCII), everywhere it is compared.
  - Without `posts.prefix` the sitemap listed `domain/` and `domain//categories`. It now uses `posts`, like PostsBuilder; `prefix: ''` keeps its root URLs.
  - Blade 5.2's `{{ $x or 'default' }}` printed `1`. `LegacyBladeDirectives` restores 5.2's echo defaults (invariant 10).
  - `create:page --parent` matched any basename under `pages/`, including `images/` folders and files. Now only folders that hold a page.

## Waves

Each wave has a type:
- **R (refactor):** the golden diff must be empty.
- **B (behaviour):** the expected diff is declared up front and approved by Thomas.

Each wave is one branch off `modernize`, in its own worktree session. Thomas merges.

**Execution order** (wave numbers are names, not order): 0 → 1 → 2 → 6 → 3 → 5 → 4 → 5b → 4b → 4c → 7 → 9 (agent-ready, last before release) → release. Wave 8 is dropped and Wave 10 is deferred; see their entries.

**Status (2026-12-03):** every wave in that order is merged into `modernize`; Wave 4b step 2 (dependency graph) was not needed (warm rebuilds take 0.13–0.33 s). Output is identical to `reference-wave5b` on all corpus sites. Next: the release, cut by Thomas.

**Goal behind 4b and 4c:** a change seen by Vite's file watcher rebuilds exactly what it affects. Only the HTML files and images that actually change are written. That gives a fast edit loop without giving up correctness.

### Wave 0: Golden-master harness (tooling)

- **Scope:** `tools/golden/` and `tests/fixtures/site/`.
- **Harness commands:**
  - `snapshot`: one-time capture of the corpus into `~/flatblog-golden/snapshots/`.
  - `build --engine <checkout> --php <bin> --out <dir>`: copy each snapshot to scratch and run `<php> <engine>/flatblog build` inside it. Store `build/` with a sha256 manifest, time and peak memory.
  - `compare <a> <b>`: list changed, added and removed files with a unified diff.
- **Engine checkouts:** each one has its own `vendor/`. Run 0.2.3 from a separate worktree with `php74 composer install`.
- **Fixture site:** it covers posts with explicit dates, categories, pagination, nested pages, the frontpage, images, media, the sitemap, `@import`, and `file:` and `dir:` references. `flatblog-scaffold` is a possible starting point.
- **Constraint:** the harness must not rely on PHPUnit, because it has to bridge PHP 7.4 → 8.x. Plain bash and PHP are fine.
- **Done when:**
  - The snapshots and the baseline exist.
  - Two baseline builds compare as identical.
  - Clock-dependent output is documented.
  - The README holds the exact commands.

### Wave 1: Remove the Config singleton (R)

- **Scope:**
  - `src/Core/Config.php`, `src/dependencies.php` and the affected tests.
  - Move the `Fake*` test doubles from `src/` to `tests/`.
  - Delete the empty `builders.php` and `parsers.php`; nothing references them.
  - Leave the `new` command alone, because it is CLI surface.
- **Done when:**
  - Invariant 4's grep is clean.
  - The full suite passes on php74, including `SitemapBuilderTest`, which currently fails only in the full run because of the singleton leak.
  - The golden diff is empty.
- **Parallel:** this wave can run alongside Wave 0 because their files don't overlap. The golden check runs after Wave 0 has merged.

### Wave 2: PHP floor and dependencies (R + one declared diff)

**What we know about PHP 8.** On PHP 8, undefined template variables and array keys raise warnings, not notices. CLI PHP prints them into the rendered HTML, for example inside `<meta name="description">`. Upgrading Netlify's `PHP_VERSION` under the **old** engine would therefore break live pages on three of the four corpus sites. Sites must not move to PHP 8 before they run the new engine.

**How the old engine was checked on PHP 8.** Engine 0.2.3 was installed on Herd's `php85` with `composer install --ignore-platform-reqs`. With `display_errors=stderr` its output equals the php74 baseline byte for byte. The one difference: the PHP 7.4 warning that the baseline prints into two pages of one corpus site disappears. So the PHP version itself changes nothing else, and Wave 2 compares directly against the php74 baseline. No bridge wave is needed.

- **What:**
  - **PHP errors never go into output. They are collected and summarized at the end of the build** (see *Build diagnostics* below).
  - `"php": "^8.4"`, plus `config.platform.php` set to `8.4` so the lock resolves for the floor.
  - Latest versions of:
    - `illuminate/collections` (replacing `tightenco/collect`)
    - `illuminate/view` through `duncan3dc/blade` 4.17
    - `symfony/yaml`
    - PHPUnit and Mockery
  - Flysystem 3, with the in-memory adapter replacing vfs.
  - `cakephp/chronos` → `nesbot/carbon` 3, using `CarbonImmutable`.
  - Drop `selvinortiz/flux` in favour of a plain regex.
- **Build diagnostics:**
  - During content parsing and template rendering, an error handler collects every warning, notice and deprecation. It returns `true`, so control flow is exactly what PHP would do anyway. Exceptions and fatal errors still fail the build as today.
  - Each entry records:
    - severity and message
    - where it was raised: the source Blade template, mapped from the compiled view's `/**PATH … ENDPATH**/` marker; otherwise file and line
    - which output page or content entity was being built
  - **Grouping:** identical entries (same severity, message and location) are merged into one row, with a count and the affected pages. The first 3 pages are shown, then "+N more".
  - **Split:** site issues (templates and content) are listed in full. Engine and vendor deprecations collapse to one count line, and `-v` expands them.
  - At the end of `build`, a formatted summary is printed with Symfony Console styles. Nothing is printed when there are no issues. **The exit code stays 0.** Failing on warnings (`--strict`) waits for Wave 6, because it needs staging builds so a failure can't take the site down.

    ```
     Build finished · 287 files · 1.02 s

     ! 3 site warnings (14 occurrences)

       Undefined variable $seo_description          ×9
         resources/views/layouts/master.blade.php
         blog/, blog/page/2/, blog/kategori/ … +6 more

       Undefined array key "extraIcon"              ×4
         resources/views/partials/price-card.blade.php
         priser/

       foreach() argument must be of type array|object, null given   ×1
         resources/views/pages/expertise.blade.php
         dk/det-laver-vi/

     · 12 deprecations in vendor code (run with -v to list)
    ```
  - Console output is not part of the golden diff. Cover this with PHPUnit tests on their own in-memory site: no warning text in the HTML, duplicates merged, pages listed, exit code 0. Don't change `tests/fixtures/site`, because that invalidates the fixture's golden baseline.
  - Wave 3 later moves this onto the event dispatcher. Keep the collector a small class of its own, wired in `dependencies.php`.
- **Declared diff, the only one allowed:** the warning line `Warning: Invalid argument supplied for foreach() …` disappears from those two pages. Any other diff means stop and report.
- **Carbon timezone pitfall:**
  - Carbon 3's `createFromTimestamp()` defaults to UTC, while Chronos uses PHP's default timezone. Posts without `date:` fall back to their `settings.yml` mtime, so pass the timezone explicitly.
  - The golden harness pins UTC, so **it cannot catch this**. A PHPUnit test with a non-UTC default timezone and an mtime near midnight is required.
  - Templates only call `->date->format(...)`.
- **Container:**
  - First check whether current `mnapoli/silly` with `pimple/pimple` 3 resolves on 8.4–8.6. `commands.php` uses Silly's expression syntax, so replacing Silly would rewrite the CLI layer inside a refactor wave.
  - Today only `config` is shared, through `\Pimple::share()`. Every other service is rebuilt on each lookup. Pimple 3 shares by default. Keep today's semantics exactly: wrap non-shared services in `$c->factory()`. Making more of them shared is a Wave 4 concern.
- **Listing order:** Flysystem 1 sorted every listing with `strcasecmp`. Flysystem 3 doesn't, so `Filesystem\Listing` reproduces that order. It feeds the sitemap, `dir:`, `file:` resolution and image collisions.
- **Attribution:** if an unexpected diff appears, build 0.2.3 on `php85` the same way (`--ignore-platform-reqs`, errors to stderr). That separates "PHP version" from "engine change".
- **Already verified:** `@import(...)` is resolved before YAML parsing, and no corpus `settings.yml` has a bare value starting with `@`.
- **Done when:**
  - Golden against the php74 baseline shows only the declared diff, on `php85` (Netlify, binding) and `php84`. `php86` is reported.
  - The suite is green on 8.4, 8.5 and 8.6.
  - There are no deprecations from `src/` or `tests/`. Vendor deprecations are listed.
  - Each corpus site's build ends with the diagnostics summary. The summary shows the warnings that used to land in pages, merged and attributed to templates.
- **Parallel:** runs alone.

### Wave 3: Events and build report (B, CLI output only)

- **What:**
  - Add a PSR-14-style dispatcher with these events: `BuildStarted`, `EntityDiscovered`, `PageRendered`, `ImageProcessed`, `BuildFailed`, `BuildFinished`.
  - Add listeners for a progress bar, a `--json` log and a timing report.
  - `--json` emits one JSON object per line (NDJSON) on stdout, with a versioned schema. It is the language-neutral API that the Vite plugin (Wave 4c) consumes.
  - The Wave 2 diagnostics collector becomes a listener.
- **Done when:** `build/` has an empty diff. Only the console output changes.

### Wave 4: Single-pass site model (R)

- **What:**
  - Parse content once into a `Site` model shared by all builders. Today posts and pages are parsed 3×.
  - Fix the O(n²) relations lookup and `buildCategoryList()` being recomputed for each page.
- **Done when:** the golden diff is empty and time is measurably lower on the largest sites.

### Wave 4b: Incremental builds (R for output, B for the CLI), in two steps

**Step 1: warm watch.** This step can't go stale.
- `flatblog watch --stdio` keeps the process and the parsed `Site` model warm.
- On every change it does a full in-memory render and passes the result through Wave 6's hash-compared writer. Only files that actually changed are written.
- Measure the latency on the largest corpus sites.

**Step 2: render-skipping through a dependency graph.** Only if step 1's measured latency is too slow. Today a full build takes 0.07–1.7 s and step 1 removes the process boot, so step 2 may never be needed. "Under 100 ms" is a target, not a measurement. Step 2 is specified below.

**Correctness invariant:** for any sequence of changes, an incremental build produces exactly the same `build/` as a full build. A test applies change sequences to the fixture and compares incremental against full output. This test is the definition of done. A dependency that is missed would leave stale pages, so this invariant beats speed.

- **Dependency graph,** recorded during every build and stored in `temp/`. For each output file it lists the inputs read:
  - the content files: `settings.yml`, Markdown, everything pulled in through `@import`, `file:` and `dir:` (including the directory listing itself for `dir:`)
  - every Blade view rendered, including `@include`, `@extends` and components (captured through the view factory's creating/composing hooks)
  - `config.yml`
  - **collection deps:** the post index, category pages, pagination, related posts and the sitemap depend on the set of posts and on their list metadata (title, date, category, slug, summary, image), not on the bodies.
- **Change classification:** given a set of changed paths:
  - A body-only change to an entry re-renders that entry's page, plus any page recorded as rendering its body.
  - A metadata change to an entry also re-renders the collection pages that list it.
  - An added, removed or renamed entry, or a change to `config.yml`, is structural and triggers a full build.
  - A template change re-renders every page whose render used that view.
  - An image or media change copies or processes only that file. A change in an `images/` or `dir:` folder listing also re-renders pages that depend on the listing.
  - Unknown paths fall back to a full build. Wrong-but-safe beats fast-but-stale.
  - **Open mechanism:** there is no way yet to know which pages render another entry's body. A spike must solve this, or treat a body change as a metadata change.
  - **Spike first:** check whether duncan3dc/blade's view hooks fire for `@include`, `@extends` and components. Templates that read files or `getenv()` directly are invisible to the graph, so the fallback rule applies to them.
- **CLI:** `flatblog build --changed <path>…` handles one-shot incremental builds for any watcher, including browserSync on Mix sites. `flatblog watch --stdio` is a long-running process: the plugin sends changed paths as JSON lines, and the engine keeps the parsed `Site` model (Wave 4) and the graph warm in memory and answers with Wave 3 events.
- **Writes** go through Wave 6's owned, hash-compared writer, so even an over-estimate rewrites nothing that didn't change.
- **Production builds** (`flatblog build` without `--changed`, `vite build`, Netlify) are always full builds. Incremental is a dev-loop feature.
- **Long-running process hygiene:**
  - Call `clearstatcache()` per batch.
  - Reset Blade's view-finder and factory caches.
  - Install a fresh diagnostics collector per build.
  - Restart automatically when `vendor/`, `config.yml` or the engine itself changes.

### Wave 4c: Vite plugin and `@vite` directive (B, opt-in)

- **`vite-plugin/`** in this repo:
  - It is the npm package `vite-plugin-flatblog`, written in TypeScript and shipped as compiled ESM with type declarations, with its own `package.json`.
  - It is marked `export-ignore` in `.gitattributes`, so Composer installs on Netlify never ship JavaScript.
  - It lives in the same repo so the protocol and the plugin change in one commit and can be tested end to end against the fixture site.
- **Plugin, dev mode:**
  - It writes a hot file in `temp/` containing the dev-server URL, and removes it on close.
  - Build mode is passed explicitly (`--vite=build`) and ignores the hot file. A stale hot file left by a crash therefore can never put dev-server URLs into production HTML. That matters especially for sites that commit `build/`.
  - It hooks into Vite's watcher for `pages/`, `posts/`, `resources/views/`, `media/` and `config.yml`.
  - It debounces and batches changes and sends them to `flatblog watch --stdio`, restarting the process if it dies.
  - It triggers a browser reload only when an HTML file was actually written, and only for pages that changed.
  - Engine diagnostics go to Vite's logger, and errors appear in Vite's browser error overlay.
- **Plugin, build mode:** it runs a full `flatblog build --json` in `closeBundle`, once Vite has written its manifest.
- **Engine:** a `@vite([...entries])` Blade directive (see [vite.md](vite.md)).
  - It emits `@vite/client` and dev module URLs only when the process was started with `--vite=dev` (the plugin passes it to `watch --stdio`) **and** the hot file exists. A plain `flatblog build` and `--vite=build` always use the manifest and ignore the hot file, so a stale hot file, or a dev server running in another terminal, can never leak dev URLs into production or committed HTML.
  - Otherwise it reads Vite's manifest and emits hashed `<script>`, `<link>` and preload tags, including the CSS imported by JS entries.
  - A missing manifest or entry is a site warning (build diagnostics), not a crash, and prints nothing for that entry.
  - The manifest path and base come from `config.yml` with sensible defaults.
  - It replaces the scaffold's hand-written `getenv('VITE_PRODUCTION')` and `localhost:5173` block. That block also prints a stray `echo` into the page.
- **Blade compatibility:** `@vite` must be registered next to `LegacyBladeDirectives`' Blade 5.2 allow-list. Everything else stays 5.2.
- **Done when:** the fixture site with a Vite setup passes an end-to-end test in both dev mode (a change leads to exactly the expected files being written and a reload) and build mode. Switching the scaffold to the plugin happens during the rollout, not in this wave.

### Wave 5: CommonMark (B)

- **What:** swap the parser behind `ContentParserContract`.
  - Configure it to match Markdown Extra where sites rely on it (tables, footnotes, attributes, `markdown="1"`).
- **Outcome:** CommonMark is opt-in per site (`markdown: commonmark` in `config.yml`); ParsedownExtra stays the default. The default flips only in a later major release, once every site has been checked during rollout.
- **Done when:** the declared diff has been reviewed by Thomas.

### Wave 5b: CommonMark as the default (B, next major release)

- **What:** `league/commonmark` with `ParsedownCompatExtension` is the default Markdown parser. No `markdown:` key (or no `config.yml`) means CommonMark.
- **Escape hatch:** `markdown: parsedown` in `config.yml` keeps ParsedownExtra 0.7, byte-identical to the previous default (checked with a plain `compare` on both corpora). It stays supported, together with its Composer pin.
- **Compat extension** reproduces Parsedown where sites depend on it: bare `http(s)://` linking, merged adjacent quotes, entities as written, `~~` only, emphasis Parsedown accepted without flanking rules (`** text**`), code blocks without the trailing newline (blank-line runs collapse to one), link destinations as written (not percent-encoded), and an HTML block right after a list or quote staying inside it. `ParsedownCompatTest` checks each against the real ParsedownExtra.
- **Not supported (Markdown Extra):** abbreviations (`*[HTML]: …`) and `markdown="1"` on HTML blocks. No corpus site uses them; a site that does sets `markdown: parsedown`. Footnote bodies render as HTML instead of escaped text (the known bug, fixed).
- **Golden:** the 12 corpus sites (main + extra) are identical or equivalent after `compare --html-normalize` against the Parsedown references. The fixture differs only by footnotes, abbreviations and `markdown="1"`. `reference-wave6` no longer matches the default output, so the next reference is built after this merges.
- **Invariant 2** (default reproduces old output) has an explicit exception for this switch, see `AGENTS.md`.


### Wave 6: Safe builds and correct paths (B), runs right after Wave 2

This wave fixes a problem sites hit today (Mix/Vite output deleted, workarounds in build scripts), so it is pulled forward to run directly after Wave 2. It needs Flysystem 3 from Wave 2.

- **What:**
  - **Write only what changed, and own only what we wrote.** This replaces today's delete-everything-except-an-extension-list.
    - Engine keeps a manifest of the files it wrote last time: `temp/build-manifest.json`, path → xxh128 (manifest version 2 since Wave 4; sha256 was too slow on image-heavy sites).
    - Every page, image and media file is first produced in memory or in a staging area. Nothing in `build/` is touched until the whole build has succeeded. If anything fails, `build/` stays exactly as it was.
    - After success, these are the only changes to `build/`:
      - files whose content changed (hash differs) are written
      - new files are written
      - files that were in the previous manifest but are no longer produced are deleted
    - Files the engine didn't write are never deleted, whatever their extension. That covers Mix and Vite output (css, js, `.vite/manifest.json`, hashed images, source maps), `robots.txt`, `sitemap.xml` and fonts. The build order between Mix/Vite and flatblog stops mattering, and the `cp sitemap.xml/robots.txt` workarounds in site build scripts become unnecessary.
    - Unchanged files keep their mtime. In watch mode (browserSync), only files that actually changed trigger a reload.
    - **No manifest means delete nothing.** `temp/` is git-ignored in every site, so a fresh Netlify clone never has a manifest. That build only writes; it never deletes. A Vite or Mix `manifest.json` therefore survives. A one-off `flatblog build --clean` applies today's extension rule once, for local folders that hold leftovers from the old engine.
    - **Declared diff:** the golden harness always builds from a fresh copy without a manifest. Stale files that today's engine deletes, such as the fixture's `build/stale/index.html`, now stay.
    - **Required test:** two builds in a row. The second build must keep foreign files and remove stale files the engine owns. The golden harness can't show this, because it wipes scratch.
    - Skipping the re-render of pages whose inputs didn't change is Wave 4b.
  - `--strict`: if the build diagnostics (Wave 2) report any site warning, the build fails with exit code 1 and the summary.
    - Because of staging, a strict failure never removes the live site. The staging build works as the dry run, in one pass.
  - `--dry-run`: run the whole build against an in-memory filesystem (Flysystem 3), print the diagnostics, and write nothing.
  - Fix path handling: anchored prefixes and multibyte-safe case.
  - Make `PostMaker` write all 12 keys.
  - Make `MediaFolderBuilder` recursive.
  - Make `file:` resolution exact.
- **Done when:** the declared diff is approved.

### Wave 7: Image pipeline (B, opt-in)

- **What:**
  - Make extensions case-insensitive, and add `jpeg` and `avif`.
  - Add opt-in nested output paths to avoid collisions.
  - Add opt-in resize and WebP/AVIF variants through GD or Imagick, chosen at runtime.
  - **Content-hash cache:** processed variants are cached in `temp/` under the key (source xxh128 + options). An unchanged image is never reprocessed, not even in a full build. Combined with Wave 6's hash-compared writes, an unchanged image is never rewritten either. In watch mode, Wave 4b processes only the image that changed.
- **Gate:** the Wave 0 measurements.
- **Done when:** existing sites have an empty diff with the defaults.

### Wave 8: Parallel builds (dropped)

**Decision after Wave 4:** builds take 0.1–1.4 s on all 12 sites. In watch mode (Wave 4b), only changed files are written. A worker pool's startup cost would be about as large as the whole build, so this wave is dropped. Reopen it only if a future site is an order of magnitude bigger. The amphp spike and the `TaskRunner` idea stay documented here for that case.

### Wave 9: Agent-ready (last wave before release)

**Goal:** the engine, and every site built with it, is easy to work with from any coding agent: Claude Code, Claude Desktop, Codex CLI and Codex Desktop, Cursor, and others. Write this against the finished engine, so it describes what is actually there.

- **Docs as small Markdown files.** Each file covers one topic, is at most about 150 lines (roughly 2k tokens), and puts its rules first, then examples, then gotchas. `docs/README.md` is a one-screen index that says which file answers which question, so an agent reads only what it needs and context windows stay small.
  - `config-yml.md`
  - `settings-yml.md`: pages and posts, every key, its default, and whether it is required
  - `references.md`: `file:`, `dir:` and `@import(...)`
  - `templates.md`: the Blade 5.2 subset, plus the variables each template receives
  - `urls.md`: output paths, slugs, categories and pagination
  - `images-and-media.md`
  - `markdown.md`: CommonMark, the compat behaviour, the `markdown: parsedown` escape hatch, and unsupported Markdown Extra features
  - `vite.md`
  - `cli.md`
  - `diagnostics.md`
  - `protocol.md` (exists)
  - `upgrading.md`
  - `troubleshooting.md`
- **One source of agent instructions.**
  - `AGENTS.md` is the cross-tool standard, read natively by Codex and many others. It becomes the single file for engine-development rules: today's invariants and agent rules.
  - `CLAUDE.md` shrinks to an import of `AGENTS.md` plus Claude-only notes, so the two can't drift.
- **A site-side agent kit.** `flatblog agents:init` writes the following into a site, and never overwrites an existing file unless given `--force`:
  - an `AGENTS.md`: this site's folders, commands and conventions, linking to the engine docs under `vendor/wackystudio/flatblog-engine/docs/`
  - a `CLAUDE.md` that imports it
  - a Claude Code skill, `.claude/skills/flatblog/SKILL.md`
- **A machine-friendly CLI.** Each command has `--json` output:
  - `flatblog check`: a full validation without writing, giving structured diagnostics with `file:line` and a fix hint
  - `flatblog list`: pages, posts and categories, each as source → URL → output file
  - `flatblog explain <path>`: which outputs a source file affects
  - `flatblog schema`: JSON Schema for `config.yml` and `settings.yml`, for editors and agents
  - `create:page` and `create:post`: produce complete, valid files
  - `delete <path|glob>`: removes pages or posts; `add:images <entry> <files…>`: copies images into an entry's `images/` and references them
- **Safety lives in the CLI, so every agent gets it.**
  - Every path is confined to the site root.
  - Destructive or bulk commands (`delete`, multi-entry changes) print a dry-run summary by default and act only with `--yes`.
  - Each mutating command ends with `check` and prints `git status` when the site is a git repo, so every change can be reviewed and undone.
- **No MCP server.** An agent with a shell (Claude Code, also in Claude Desktop's Code tab, and Codex CLI or Desktop) reads the skill and docs and runs the CLI. That covers "create a page", "remove all posts" and "pull every image into this page". Revisit `flatblog mcp` (on `mcp/sdk`, a thin layer over the same commands) only if someone needs this from a chat client without a shell.
- **Done when:**
  - Every documented rule is covered by the fixture site or a test.
  - No doc file exceeds its size budget.
  - A scripted scenario works: in a fresh copy of the scaffold, run `agents:init`, then `create:post` and `create:page`, then `check --json`, and the result has no diagnostics.
  - The scenario continues with `add:images`, then `delete` on all posts (dry run, then `--yes`), and still builds cleanly.

### Wave 10: Blaze (deferred)

Since Wave 2, `LegacyBladeDirectives` keeps `<x-…>` tags as plain text, and no site uses components. Blaze would first need a per-site opt-in to modern Blade.

### Release and migration

Thomas cuts the release; the orchestrator prepares it but doesn't do it.
- `docs/upgrading.md` covers:
  - Netlify `PHP_VERSION=8.5`
  - `composer require`
  - removing the `cp sitemap.xml/robots.txt` workarounds
  - the PHP warnings that now appear in the build summary instead of in pages
  - the `markdown: parsedown` escape hatch
  - the optional Vite plugin
- **Sites are not rolled out one by one.** Each site migrates when it next needs work. All 12 known sites already build on the new engine (golden corpus).
- Never set Netlify's `PHP_VERSION` to 8.x on a site that still runs the old engine, because warnings would print into its pages.

## Parallel-safety

These files are touched by most waves: `src/dependencies.php`, `src/Builders/*`.

| Pair | Parallel? |
|---|---|
| Waves 0 + 1 | Yes |
| Wave 9 (agent-ready) | Last; after 4c and 7 |
| Wave 2 | No, runs alone |
| Waves 3 + 5 | Possible, if Wave 5 touches only the parser class and one wiring line. Otherwise sequential. |
| Waves 4, 4b, 4c, 6 and 7 | Sequential with each other |
