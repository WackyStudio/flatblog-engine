# Golden-master harness

`tools/golden/golden` checks that an engine change keeps the generated `build/` output byte-for-byte identical. If the output does change, it shows exactly what changed. It is plain bash with no PHPUnit, so the same harness works for engines on PHP 7.4 through 8.x.

Everything the harness reads or writes lives **outside the repo** in `~/flatblog-golden/`. The repo is public, so site names and client content never go in it. To use another root, set `FLATBLOG_GOLDEN_HOME`. Use the same value for every build you want to compare (see [Stable paths](#stable-paths)).

```
~/flatblog-golden/
  corpus.txt              one "name path" per line (the real site repos, read-only)
  engine-0.2.3/           detached worktree of the baseline engine, with its own vendor/
  snapshots/<name>/       frozen copy of each site, taken once
  snapshots/<name>.source.txt   where and when the snapshot was taken (git rev, dirty count)
  baseline-0.2.3/         output of engine 0.2.3 on php74; never edited or regenerated (made read-only)
  scratch/<name>/         working copy for the current build of a site (wiped every build)
  runs/                   suggested home for candidate and drift builds
```

## Commands

The examples set two shell variables first:

```bash
HERD="$HOME/Library/Application Support/Herd/bin"
G="$HOME/flatblog-golden"
```

### `snapshot` (one time)

```bash
tools/golden/golden snapshot
```

For each corpus line, `snapshot` copies the site into `snapshots/<name>/` with `rsync -a`.

- **mtimes are kept.** A post without `date:` takes its date from its `settings.yml` mtime.
- **Excluded:** `.git`, `vendor/`, `node_modules/` and `temp/` at the site root.
- **`build/` is kept,** because the engine leaves js/css/fonts there when it rebuilds.
- **Existing snapshots are never overwritten.** An existing name is skipped with a message. To retake a snapshot, a human deletes it on purpose, and the baseline for that site is then invalid.

The site repos themselves are only read. The harness never builds in them.

### `build`

```bash
tools/golden/golden build --engine <checkout> --php <bin> --out <dir> [--only name1,name2]
```

`build` builds every snapshot plus the fixture site (`tests/fixtures/site`, named `fixture`). It does these steps for each one:

1. `rm -rf scratch/<name>`, then `rsync -a` the snapshot into it and create an empty `temp/` for Blade's compile cache.
2. In `scratch/<name>/`, run the command below. It runs under `env -i` with `PATH=/usr/bin:/bin:/usr/sbin:/sbin`, `HOME` and `LC_ALL=C`, and it is timed with `/usr/bin/time -l`:
   ```bash
   <php> -d date.timezone=UTC -d pcre.jit=0 <engine>/flatblog build
   ```
3. Store the results in `<out>/<name>/`:

| File | Contents |
|---|---|
| `build/` | copy of the resulting `build/` |
| `manifest.sha256` | `sha256  relative/path`, byte-sorted (`LC_ALL=C`) |
| `exit_status` | exit code of the PHP process |
| `stdout.txt`, `stderr.txt` | console output |
| `time.txt` | raw `/usr/bin/time -l` output |
| `metrics.txt` | wall seconds and peak RSS in bytes (PHP process only, not the rsync) |

It also writes `<out>/build-info.txt` and `<out>/summary.tsv`:

- `build-info.txt` records the engine path, git rev and dirty count, the PHP binary and version, the timezone, the repo rev the fixture came from, and the time and host of the build.
- `summary.tsv` has one row per site: exit status, wall time, peak RSS and file count. The same table is printed at the end of the run.

These rules apply to `build`:

- `--engine` must contain `flatblog` and its own `vendor/`, installed with a PHP compatible with `--php`. Never symlink or copy `vendor/`.
- `--out` must not exist, or must be empty. Results are never overwritten.
- The exit code is non-zero if any site's build exits non-zero. Every site is still built.
- **The fixture always comes from the repo that holds this script, not from `--engine`.** The 0.2.3 checkout has no fixture.

**Changing the fixture means the stored baseline's `fixture/` no longer applies.** The output of a fresh 0.2.3 rebuild then becomes the fixture reference (see the drift check below). Say so in the PR.

### `compare`

```bash
tools/golden/golden compare [--names-only] [--html-normalize] <a> <b>
```

`compare` takes two `build` output directories. For each site it reports:

- `identical`, or `DIFFERS` with a list of `changed`, `added` and `removed` files from the manifests
- a changed exit status, with a diff of stderr and stdout
- a unified diff for each changed text file, or `Binary files … differ`

`--names-only` skips the diffs.

`--html-normalize` (added in Wave 5) compares changed `.html` files semantically instead of byte for byte:

- Each side goes through `tools/golden/html-normalize.php`, which parses the page with PHP's HTML5 parser (`Dom\HTMLDocument`) and prints a canonical form, one node per line.
- **Treated as equal:** entity spelling (`&#39;`, `&apos;`, `'`), attribute order and quoting, `<br>` vs `<br />`, class-list whitespace, and insignificant whitespace (runs collapse to one space; whitespace next to a block-level boundary is dropped). Stray end tags the HTML5 parser ignores (`</a>` with no open `<a>`) drop out too.
- **Kept exactly:** the text of `<pre>`, `<textarea>`, `<script>` and `<style>`, comments (whitespace collapsed), every element, attribute value and text character.
- A changed file whose normalized forms match is not listed and does not count. A site where every change is equivalent prints `equivalent after HTML normalization (N changed files)`. Otherwise the diff shown is the unified diff of the **normalized** forms.
- Non-HTML files are compared byte for byte, as without the flag.
- The normalizer needs PHP 8.4+. It runs with `php` from `PATH`; set `FLATBLOG_GOLDEN_NORMALIZE_PHP` to use another binary, e.g. `FLATBLOG_GOLDEN_NORMALIZE_PHP="$HERD/php85"`.

Use it for behaviour waves where byte-identical output isn't expected (Wave 5's Markdown parser swap). A refactor wave still needs a plain `compare` with exit code 0. To see what normalization hid, diff the raw files: whitespace-only changes disappear under `tr -d ' \n\t'`.

A site that is present on one side only counts as a difference. Console output (stdout and stderr) that differs while `build/` and the exit status match is reported, but it does not count, because Wave 3 changes console output on purpose. Timings are never compared.

Exit codes: 0 means no differences, 1 means differences, 2 means a usage error.

Empty directories are not tracked, because the manifest lists files only.

## How the baseline was made (Wave 0)

The tag `0.2.3` does not exist in the local repo. `git tag` stops at `0.2.2`, so the baseline engine is pinned by commit `3953a08` (= `master` = what the sites install as `0.2.3`/`dev-master`).

```bash
git -C <flatblog-engine repo> worktree add --detach "$G/engine-0.2.3" 3953a08
(cd "$G/engine-0.2.3" && "$HERD/php74" "$HERD/composer" install)
tools/golden/golden snapshot
tools/golden/golden build --engine "$G/engine-0.2.3" --php "$HERD/php74" --out "$G/baseline-0.2.3"
# determinism check: a second build must compare identical
tools/golden/golden build --engine "$G/engine-0.2.3" --php "$HERD/php74" --out "$G/runs/baseline-rerun-1"
tools/golden/golden compare "$G/baseline-0.2.3" "$G/runs/baseline-rerun-1"
```

## Checking a candidate (every later wave)

1. In your wave worktree, run `composer install` with the PHP the wave targets.
2. Build the candidate:
   ```bash
   tools/golden/golden build --engine "$PWD" --php "$HERD/php74" --out "$G/runs/<wave>-<shortsha>"
   ```
3. Compare it against the baseline:
   ```bash
   tools/golden/golden compare "$G/baseline-0.2.3" "$G/runs/<wave>-<shortsha>"
   ```
   A refactor wave needs exit code 0. For a behaviour wave, paste the `--names-only` list and the relevant diffs into the PR as the declared diff.
4. **Drift check (optional, recommended whenever step 3 shows a diff you don't expect).** Rebuild 0.2.3 now, on the same PHP the baseline used, and compare it to the stored baseline:
   ```bash
   tools/golden/golden build --engine "$G/engine-0.2.3" --php "$HERD/php74" --out "$G/runs/drift-$(date +%Y%m%d)"
   tools/golden/golden compare "$G/baseline-0.2.3" "$G/runs/drift-$(date +%Y%m%d)"
   ```
   Then read the result:
   - If the drift build differs from the baseline, the environment changed (clock, PHP build, filesystem), not the engine.
   - In that case, compare the candidate against the drift build. That isolates what the engine changed.
5. A wave that changes PHP version (Wave 2) can also build 0.2.3 on the new PHP, if 0.2.3's dependencies run there. That separates PHP-version effects from engine changes.

## Determinism and known environment-dependent output

Two consecutive 0.2.3 builds on php74 compare identical on all corpus sites and the fixture (Wave 0, 2026-12-02). Still, some output depends on the environment:

- **Clock.** One corpus site renders `date('y')` in its footer, which is `26` in the baseline. From 1 January 2027, every page of that site differs from the baseline by that one string.
  - A fresh 0.2.3 rebuild shows the same change, so use the drift check (step 4) and compare candidates against the drift build.
  - A scan of all corpus `resources/views` for `date(`, `now()`, `time()`, `strtotime`, `mktime`, `strftime`, `DateTime`, `Carbon`/`Chronos`, `diffForHumans`, `getenv`, `$_SERVER`/`$_ENV`, `rand`, `shuffle` and `uniqid` found nothing else. No 2026 date appears anywhere in the baseline output.
- **mtimes.** A post without `date:` is dated from its `settings.yml` mtime, and `rsync -a` keeps it.
  - Retaking a snapshot, or copying it without `-a`, changes those dates.
  - Every fixture post has an explicit `date:`, because git does not keep mtimes.
- **Timezone.** Mtime-based dates go through `Chronos::createFromTimestamp`, which uses PHP's default timezone. The harness pins it to `-d date.timezone=UTC`, because php74 under Herd has it unset and php85 has it set to UTC. Override it with `FLATBLOG_GOLDEN_TZ`. Changing it invalidates the comparison.
- **PHP warnings end up in the HTML.** In CLI PHP, `display_errors` writes to stdout. A warning raised inside a Blade render is captured into the page. One corpus site has such a warning in two pages (`Invalid argument supplied for foreach()`), with the absolute path of the compiled view in the scratch dir.
  - The harness does **not** suppress this, because it is real output.
  - The warning text and default `error_reporting` differ between PHP 7.4 and 8.x, so expect (not yet observed) a diff here in Wave 2. Use step 5 to attribute it.
- **PCRE JIT.** Herd's PHP could not allocate JIT memory in the harness runs and prints a warning on the first `preg_*` call. The harness passes `-d pcre.jit=0` so the warning can never land in a page.
- **Directory listing order.** Flysystem 1 sorted every listing by path with `strcasecmp`, and since Wave 2 `Filesystem\Listing` keeps that order. That order feeds the sitemap, `dir:` arrays, the first-match `file:` lookup, which duplicate image name wins, and (because of the `sortByDesc` bug) post order on category pages.
  - Because the listing is sorted, its order doesn't depend on the filesystem.
- **Environment variables.** Builds run under `env -i`, so templates that read `getenv()` see nothing. The corpus views don't call `getenv()`, but the public scaffold does (`VITE_PRODUCTION`).

## Stable paths

The output embeds absolute paths. The warning text above, for example, includes `<FLATBLOG_GOLDEN_HOME>/scratch/<name>/temp/<sha1>.php`, and the sha1 is derived from the absolute view path. The harness keeps these paths stable instead of normalizing output:

- Every build of a site uses the same `scratch/<name>/` path, whatever `--engine` and `--out` are.
- Baseline and candidate builds must therefore run with the same `FLATBLOG_GOLDEN_HOME`, on the same machine layout.

A side effect is that two builds can't share a scratch dir at the same time.

Since Wave 2, PHP warnings no longer print into pages, and `reference-wave2` contains no scratch paths. Parallel sessions can therefore each use their own scratch dir: `FLATBLOG_GOLDEN_SCRATCH=$HOME/flatblog-golden/scratch-<wave>.noindex`. Keep the `.noindex` suffix (the default scratch dir has it too): otherwise Spotlight indexes every fresh copy, which inflates and destabilises wall times. Snapshots and references stay shared. If a diff ever shows nothing but a scratch path, this is the cause.

## The fixture site

`tests/fixtures/site/` is synthetic. It covers:

- **Posts:** 8 posts in 3 categories, every one with an explicit and distinct `date:`. One category name is lowercase `æ…`, which exercises the non-multibyte `ucfirst` and `strtolower`.
- **Pagination:** `paginate-lists-at: 3`, which produces `/blog`, `/blog/page/2` and `/blog/page/3`. Categories are passed to page 1 only.
- **Relations:** relations between posts, including a post related to itself.
- **Pages:** a frontpage (`pages.frontpage: home`), a nested page (`about/team`), and a page whose parent folder is not a page (`legal/privacy`).
- **Settings syntax:** `@import(...)` in a page and in a post, `file:` at the top level and nested inside a mapping, and `dir:` with a mix of images and Markdown.
- **Images:**
  - from posts and from pages
  - `png`, `gif`, `webp`, `svg` and `bmp`
  - a duplicate basename with identical content
  - `UPPER.JPG` and `photo.jpeg`, which are skipped (a known bug)
  - a non-image file in `images/`
- **Media:** a flat `media/` folder.
- **Sitemap:** generated (`skip-sitemap` is unset).
- **`build/`:**
  - a committed `build/css/site.css`, which must survive the build
  - a stale `build/stale/index.html`. Engine 0.2.3 to Wave 2 deleted it. Since Wave 6 it stays, because a fresh copy has no `temp/build-manifest.json` and the engine deletes only files a previous build recorded there
- **Markdown Extra:** tables, footnotes, attributes, `markdown="1"`, abbreviations, definition lists and fenced code. These give Wave 5 something to diff.

Templates never render `File` timestamps, because checkout mtimes differ between machines.
