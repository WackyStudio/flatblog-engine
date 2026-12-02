# Modernization roadmap (2026–2027)

The goal is to bring flatblog-engine into 2027 as a **pure-PHP** engine. That means current dependencies, a cleaner architecture, measured performance, and better file and image handling, all without changing what existing sites produce.

The rules every wave must follow are in [CLAUDE.md](../CLAUDE.md).

## Decisions

| Decision | Why |
|---|---|
| Stay pure PHP, no Laravel framework | The Aug 2025 Laravel-package branch (`upgrade-php84`, `upgraded-optimizations`) is abandoned as a direction. Branches stay until Thomas removes them. |
| Modernize in PHP, no Rust rewrite | Blade templates in every site are the lock-in. The bottlenecks are architectural (content is parsed 3×, nothing is cached), not the language. Laravel Rust (Dec 2026) is a web framework without Blade or static site generation. |
| Move to CommonMark (`league/commonmark` 2.x) | It is maintained and spec-compliant. This is a behaviour wave because some output will differ. |
| Parallelism through amphp/parallel, behind a `TaskRunner` interface | Parallelism must stay optional. A sequential runner is the default. The spike showed ~3.2× on 8 cores for CPU-bound jobs. |
| PHP: minimum 8.4, tested on 8.4, 8.5 and 8.6; Netlify sites use `PHP_VERSION=8.5` | PHP 8.4 has security support until Dec 2028. 8.6 (Nov 2026) must run without deprecations from day one. Code uses only syntax that works on 8.4, so no `\|>` or `clone with`. 8.5 is the primary benchmark target until the dependencies officially support 8.6. |
| Blaze (`livewire/blaze`) postponed | It only compiles anonymous `<x-…>` components, and no site uses them. It also needs pieces of `laravel/framework`. Revisit if templates move to components. |

## Open decisions (Thomas)

- **Netlify extensions.** Sites build on Netlify, which offers PHP 7.4–8.5 through the `PHP_VERSION` env var. Thomas confirmed this; Netlify's public docs (Oct 2026) list only up to 8.3. Before the rollout, capture `php -v && php -m` from a Netlify build log. Until then, the engine requires no extension beyond what PHP itself bundles. `intl` has been missing there before, which is why `cocur/slugify` replaced the intl-based slugger in 0.0.6.
- **Expected CommonMark diff.** This is decided after Wave 5 shows the actual diff.
- **Image URL scheme.** Nested paths would avoid collisions, but they change URLs, so the change has to be opt-in.

## Golden master

Everything lives **outside the repo** in `~/flatblog-golden/`. The repo is public, so client content and site names never go in it.

- **`corpus.txt`:** the paths of the real sites. There are four production sites, chosen because they build on 0.2.3.
- **Frozen inputs:** `snapshots/<site>/`. Each site's source is copied **once**, including its current `build/` assets. mtimes are preserved (`rsync -a`), because a post with no `date:` falls back to its `settings.yml` mtime. Every build runs from a fresh copy of the snapshot, never from the live site repo.
- **Baseline:** `baseline-0.2.3/<site>/`. It is the output of engine `0.2.3` (= `3953a08`, `master`) on PHP 7.4, stored with a sha256 manifest. It is never edited.
- **Drift check:** the harness can rebuild 0.2.3 on php74 next to the candidate. If the fresh build doesn't match the stored manifest, the environment has drifted (clock, PHP build), not the engine. Templates that use the clock, such as a `date('y')` footer, show up here.
- **Fixture site:** a synthetic fixture committed in the repo. Every post sets an explicit `date:`, because git doesn't keep mtimes.
- **Measurements:** wall time and peak memory per site and per run. Waves 7 and 8 are gated on these numbers.

## Known output-affecting bugs

**Refactor waves must keep these bugs. Behaviour waves may fix them.**

- `PostsBuilder::buildSingleCategories` throws away the `sortByDesc` result.
- `categories` is passed only to pagination page 1.
- `ImageFolderBuilder` flattens output to `build/images/{basename}` and silently skips duplicate names.
- The image extensions are case-sensitive and leave out `jpeg` and `avif`.
- `PostEntityFactory` and `PageEntityFactory` use `str_replace('posts/'|'pages/', …)` anywhere in a path.
- `ucfirst` and `strtolower` are not multibyte-safe (æ, ø, å).
- `SettingsReferencesHandler`'s `file:` resolution takes the first `str_contains` match, which can be a nested child's file. Any string containing `file:` or `dir:` triggers it.
- `MediaFolderBuilder` is not recursive.
- `BuildFileWriter::removeBuildFiles` deletes in place, so a failed build leaves a broken `build/`. Stale assets with kept extensions are never removed.
- `PostMaker` writes only 5 of the 12 required keys, so a new post won't build.
- `PostEntityFactory.php:81` does not slugify category links. A post in `æbler og øl` links to `/blog/æbler og øl`, but the category page is written to `/blog/aebler-og-oel`, so the link is dead. Found in Wave 0.
- `MarkdownContentParser` (ParsedownExtra) HTML-escapes footnote bodies (`&lt;p&gt;…`). Wave 5 should fix this. Found in Wave 0.

## Waves

Each wave has a type:
- **R (refactor):** the golden diff must be empty.
- **B (behaviour):** the expected diff is declared up front and approved by Thomas.

Each wave is one branch off `modernize`, in its own worktree session. Thomas merges.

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

### Wave 2: PHP floor and dependencies (R)

- **What:** set `"php": "^8.4"` and upgrade the dependencies, one commit each:
  - PHPUnit and Mockery latest
  - `tightenco/collect` → `illuminate/collections`
  - `symfony/yaml` latest
  - Flysystem 3, with the in-memory adapter replacing vfs
  - `mnapoli/silly-pimple` → `symfony/console` plus a minimal container
  - `duncan3dc/blade` 4.x
  - `cakephp/chronos` → `nesbot/carbon` 3, using `CarbonImmutable` to keep the immutable semantics. Carbon already arrives through `illuminate/view` → `illuminate/support`, so this removes a dependency rather than adding one.
    - **Timezone pitfall:** Carbon 3's `createFromTimestamp()` defaults to UTC, while Chronos uses PHP's default timezone. Posts without `date:` fall back to their `settings.yml` mtime, so pass the timezone explicitly or dates can shift by a day around midnight.
    - Templates only call `->date->format(...)`, so they need no changes. Danish month names through `translatedFormat` can come later as an opt-in.
  - Drop `selvinortiz/flux` and use a plain regex
- **Already verified:** `@import(...)` is resolved before YAML parsing, and no corpus `settings.yml` has a bare value starting with `@`.
- **Expected PHP-version diff:** a site template that emits a PHP warning prints the warning into the page. PHP 8 words warnings differently, so those pages may change. Attribute any such diff by building 0.2.3 on the new PHP, as described in the harness README.
- **Container:** the `config` service relies on `\Pimple::share()`, which later Pimple versions removed. The replacement container must keep exactly one `Config` per container.
- **Before planning:** run `composer why-not` to find versions that span both 7.4 and 8.x, so commit order can keep the suite runnable.
- **Done when:**
  - The suite passes on `php84`, `php85` and `php86`, with no deprecation notices on 8.6.
  - `composer why-not php 8.6` is clean, or every blocking package is listed in the report.
  - The golden diff is empty, comparing the new engine on new PHP against the baseline.
  - A `php` constraint is in `composer.json`.
- **Parallel:** run this wave alone, because it touches everything.

### Wave 3: Events and build report (B, CLI output only)

- **What:**
  - Add a PSR-14-style dispatcher with these events: `BuildStarted`, `EntityDiscovered`, `PageRendered`, `ImageProcessed`, `BuildFailed`, `BuildFinished`.
  - Add listeners for a progress bar, a `--json` log and a timing report.
- **Done when:** `build/` has an empty diff. Only the console output changes.

### Wave 4: Single-pass site model (R)

- **What:**
  - Parse content once into a `Site` model shared by all builders. Today posts and pages are parsed 3×.
  - Fix the O(n²) relations lookup and `buildCategoryList()` being recomputed for each page.
- **Done when:** the golden diff is empty and time is measurably lower on the largest sites.

### Wave 5: CommonMark (B)

- **What:** swap the parser behind `ContentParserContract`.
  - Configure it to match Markdown Extra where sites rely on it (tables, footnotes, attributes, `markdown="1"`).
- **Done when:** the declared diff has been reviewed by Thomas.

### Wave 6: Safe builds and correct paths (B)

- **What:**
  - Build into a staging directory and swap it in atomically. Remove stale files.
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
- **Gate:** the Wave 0 measurements.
- **Done when:** existing sites have an empty diff with the defaults.

### Wave 8: Parallel builds (R, conditional)

- **What:**
  - Add a `TaskRunner` interface. `SequentialRunner` is the default, and `AmpRunner` (amphp/parallel) is used when it is available.
  - Workers report back through events from Wave 3.
- **Gate:** only start this wave if the measurements show it pays on real sites.
- **Done when:** the golden diff is empty with both runners and the speedup is reported.

### Wave 9: Documentation (after the upgrade)

Write the docs against the finished engine, so they describe what is actually there.

- **Site format reference:**
  - `config.yml`
  - `settings.yml` for pages and posts, with every key and its default
  - `file:`, `dir:` and `@import(...)`
  - template variables for each template
  - the output URL rules
  - known quirks
- **Agent guide:** how to build and adjust a site. This could also ship as a skill in the private `flatblog-package` scaffold, so site projects get it automatically.
- **Done when:** every documented rule is covered by the fixture site or a test.

### Wave 10: Blaze (optional, later)

Only if templates move to anonymous components.

### Rollout

Upgrade the sites one at a time to the new release. This happens after Waves 0–6. Each site uses its own snapshot as its baseline. Sites pinned at 0.0.1 or 0.1.1 each get their own baseline first.

## Parallel-safety

These files are touched by most waves: `src/dependencies.php`, `src/Builders/*`.

| Pair | Parallel? |
|---|---|
| Waves 0 + 1 | Yes |
| Wave 9 (docs) | After Wave 8; can run alongside the rollout |
| Wave 2 | No, runs alone |
| Waves 3 + 5 | Possible, if Wave 5 touches only the parser class and one wiring line. Otherwise sequential. |
| Waves 4, 6 and 7 | Sequential with each other |
