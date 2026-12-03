# Build event protocol (`--json`), version 1

`flatblog build --json` reports the build as a stream of events instead of human output. Each event is one line of JSON on stdout (NDJSON). The stream is the language-neutral API for tools that drive the engine: the Vite plugin (`vite-plugin-flatblog`, Wave 4c) and `flatblog watch --stdio` (Wave 4b), which answers every batch of changes with the same events. The messages `watch --stdio` reads on stdin are described under [Input](#input-watch---stdio).

## The stream

- **stdout carries only events.** One JSON object per line, UTF-8, terminated by `\n`, and flushed per line. Human output is off in `--json` mode. Anything else PHP prints, such as an uncaught exception or a PHP message outside a render, goes to **stderr**.
- **Every line** has `"v": 1` (the protocol version) and `"event"` (the event name). The other fields depend on the event.
- **One build, one envelope.** A build sends `BuildStarted` first and exactly one terminal event last: `BuildFinished` on success, or `BuildFailed`. Nothing follows the terminal event in the same build.
- **Order within a build:**
  1. `BuildStarted`
  2. `EntityDiscovered`, `PageRendered` and `ImageProcessed`, interleaved as the builders run. Everything is rendered in memory first.
  3. `DiagnosticRaised`, once for each distinct issue.
  4. `FileWritten`, then `FileUnchanged`, then `FileDeleted`. These are only sent when build/ is actually published.
  5. `BuildFinished` or `BuildFailed`
- **The exit code is unchanged by `--json`.** It is 0 on success and 1 for a `--strict` violation. An exception keeps the console's usual non-zero code, and the console's error message appears on stderr.
- `-q` and `-v` don't change the stream.
- **Paths:**
  - Paths use forward slashes and are never absolute. A diagnostic `location` in engine or vendor code is relative to the engine's folder when the engine lives outside the site (see below). PHP's own pseudo-locations (such as `Unknown:0`) are passed on as they are.
  - `source` is relative to the site root, for example `posts/News/launch-day`.
  - `path` is relative to `build/`, for example `blog/news/launch-day/index.html`.
  - `url` is the site-absolute URL with a trailing slash. The front page is `/`.
- **Text** is UTF-8 and is not escaped as `\uXXXX`. Invalid UTF-8 bytes from PHP messages are replaced with U+FFFD, so every line always parses.

### Evolution

- Consumers **must ignore** event names and fields they don't know. New events and new fields can appear without a version bump.
- `v` changes only for a breaking change: a field removed, renamed, or given a different meaning, or the ordering rules above changed.
- Wave 9 made `location` relative for engine code outside the site (it was absolute). That is not a version bump: it only affects `origin: "engine"` diagnostics, which were already relative (`vendor/…`) in every installed site, and the field still means where the issue was raised.

## Events

### `BuildStarted`

| Field | Type | |
|---|---|---|
| `strict` | bool | `--strict` was given |
| `dryRun` | bool | `--dry-run` was given |
| `clean` | bool | `--clean` was given |

### `EntityDiscovered`

A post or page was read from its `settings.yml`, together with the content it references. It is sent once per entity per build.

| Field | Type | |
|---|---|---|
| `type` | `"post"` \| `"page"` | |
| `source` | string | the entity's folder, site-relative |
| `url` | string | where the entity is published |

### `PageRendered`

A Blade view was rendered into a page **in memory**. The page may still not reach build/, because a later `--strict` failure or a dry run stops it. To decide what to reload, use the file events.

| Field | Type | |
|---|---|---|
| `url` | string | e.g. `/about/`, `/` for the front page |
| `path` | string | e.g. `about/index.html` |
| `template` | string | the view name, e.g. `page`, `posts.single` |

This event also covers list pages that have no entity of their own: pagination, category pages and the category index.

### `ImageProcessed`

An image was staged for build/: an original, copied unchanged, or one of its resized or converted variants (`images:` in config.yml, see [images.md](images.md)). Each original comes first, followed by its variants. A duplicate basename that is dropped in flat mode gets no event. If its content differs, a `DiagnosticRaised` warning reports it.

| Field | Type | |
|---|---|---|
| `source` | string | site-relative |
| `path` | string | build-relative, e.g. `images/launch.png` |
| `variant` | object | only on variants: `width` (int, px), `format` (`jpeg`, `png`, `webp`, `avif`) and `cached` (bool; false when this build made it) |

Without `images:`, the events are exactly as before Wave 7: one per original, with no `variant`.

### `DiagnosticRaised`

This is a PHP warning, notice or deprecation that was collected while content was parsed and templates were rendered, and kept out of the HTML, or a warning the engine raised itself, such as a dropped duplicate image or a missing image codec (severity `warning`). Each distinct issue (severity, message and location) is sent **once, after rendering**, with how often it occurred. The human summary is built from these events.

| Field | Type | |
|---|---|---|
| `severity` | `"warning"` \| `"notice"` \| `"deprecation"` | |
| `message` | string | PHP's message |
| `location` | string | `resources/views/x.blade.php` for a template; `file:line` otherwise, site-relative inside the site (an installed engine is under `vendor/`); for an engine outside the site (a checkout or a path repository), relative to the engine's folder (`src/…`, `vendor/erusev/…`), which is how it reads under `vendor/wackystudio/flatblog-engine/` when installed; a bare site-relative path (`config.yml`, an image) for a warning the engine raises itself (image pipeline) |
| `origin` | `"site"` \| `"engine"` | `site` issues are the ones `--strict` fails on |
| `count` | int | occurrences in this build |
| `pages` | string[] | what was being built when it occurred (render pages like `about/`, or entity folders like `pages/about` while parsing); labels for display, not paths |

### `FileWritten`, `FileUnchanged`, `FileDeleted`

These come from the hash-compared writer (Wave 6). They are sent **only when build/ is published**: never for `--dry-run`, and never for a failed build.

| Event | Meaning |
|---|---|
| `FileWritten` | build/ did not hold this content, so the file was created or overwritten |
| `FileUnchanged` | build/ already held exactly this content, so the file was left alone and keeps its mtime |
| `FileDeleted` | the previous build wrote this file and this build no longer produces it; with `--clean`, also a leftover removed by the old extension rule |

Each of them has one field: `path` (build-relative). For a dev-server reload, `FileWritten` and `FileDeleted` are the signal, because an unchanged page needs no reload. Files the engine doesn't own, such as Vite or Mix output, never appear (except as `--clean` leftovers, which `--clean` exists to remove).

### `BuildFinished`

| Field | Type | |
|---|---|---|
| `dryRun` | bool | when true, `written` and `deleted` are what publishing *would* do |
| `files` | int | files this build produces (`written` + `unchanged`) |
| `written` | int | |
| `unchanged` | int | |
| `deleted` | int | |
| `diagnostics` | `{site: int, engine: int}` | distinct issues by origin |
| `timings` | `{stageMs, publishMs, totalMs}` | floats in milliseconds, rounded to 0.1. `stage` covers reading and rendering in memory; `publish` covers comparing with and writing to build/ (only planning for a dry run) |

### `Ready` (watch only)

`watch --stdio` has booted and reads messages on stdin. It is the first line, sent once, with no fields. It does not build anything by itself: send `build` for the first build.

### `RestartRequired` (watch only)

A changed path can't be picked up by the running process (see [Restart rule](#restart-rule)). This is the last line: the process then exits with 0 without building, and the driver starts a new one.

| Field | Type | |
|---|---|---|
| `paths` | string[] | the changed paths that require the restart, as they were sent |

### `BuildFailed`

build/ was not changed.

| Field | Type | |
|---|---|---|
| `reason` | `"strict"` \| `"exception"` | |
| `message` | string | the human message, or the exception message |
| `siteIssues` | int | only for `strict` |
| `exception` | string | only for `exception`: the PHP class, e.g. `InvalidArgumentException` |

## Example

This is the second build of the fixture site (`tests/fixtures/site`), after `pages/legal` was removed. It is shortened: `…` stands for lines left out, and vendor paths are cut down.

```
{"v":1,"event":"BuildStarted","strict":false,"dryRun":false,"clean":false}
{"v":1,"event":"EntityDiscovered","type":"page","source":"pages/about","url":"/about/"}
{"v":1,"event":"EntityDiscovered","type":"page","source":"pages/home","url":"/"}
…
{"v":1,"event":"PageRendered","url":"/about/","path":"about/index.html","template":"page"}
{"v":1,"event":"PageRendered","url":"/","path":"index.html","template":"frontpage"}
{"v":1,"event":"EntityDiscovered","type":"post","source":"posts/æbler og øl/høst","url":"/blog/aebler-og-oel/hoest/"}
…
{"v":1,"event":"PageRendered","url":"/blog/page/2/","path":"blog/page/2/index.html","template":"posts.all"}
{"v":1,"event":"PageRendered","url":"/blog/categories/","path":"blog/categories/index.html","template":"categories.all"}
{"v":1,"event":"ImageProcessed","source":"posts/News/launch-day/images/launch.png","path":"images/launch.png"}
…
{"v":1,"event":"DiagnosticRaised","severity":"warning","message":"Trying to access array offset on null","location":"vendor/erusev/parsedown-extra/ParsedownExtra.php:241","origin":"engine","count":6,"pages":["pages/home"]}
…
{"v":1,"event":"FileWritten","path":"sitemap.txt"}
{"v":1,"event":"FileUnchanged","path":"about/index.html"}
…
{"v":1,"event":"FileDeleted","path":"legal/privacy/index.html"}
{"v":1,"event":"BuildFinished","dryRun":false,"files":38,"written":1,"unchanged":37,"deleted":1,"diagnostics":{"site":0,"engine":7},"timings":{"stageMs":42.0,"publishMs":2.7,"totalMs":44.7}}
```

A `--strict` build with site warnings ends like this instead, and exits with 1:

```
{"v":1,"event":"DiagnosticRaised","severity":"warning","message":"Undefined variable $missing","location":"resources/views/warns.blade.php","origin":"site","count":1,"pages":["p1/"]}
{"v":1,"event":"BuildFailed","reason":"strict","message":"Strict build failed: 3 site issues. build/ was not changed.","siteIssues":3}
```

## Input (`watch --stdio`)

`flatblog watch --stdio` is a long-running process. It boots once, then reads messages on stdin and answers with the events above on stdout, in the same format as `--json`: nothing but events on stdout, anything else on stderr. Each build is a full build in memory, published through the hash-compared writer, so only files whose content changed are written and get a `FileWritten`.

### Messages

One JSON object per line (NDJSON, UTF-8, `\n`-terminated). Every message has `"v": 1` and a `"type"`.

| Message | Meaning |
|---|---|
| `{"v":1,"type":"changed","paths":["posts/News/x/content.md"]}` | these paths changed; build |
| `{"v":1,"type":"build"}` | build, without naming changes (use it for the first build) |
| `{"v":1,"type":"shutdown"}` | exit with 0, without building |

- **Paths** are site-relative (`posts/a/content.md`) or absolute. Forward slashes are expected; backslashes are accepted. Every batch gets a full build today, and the paths are used for two things:
  - the [restart rule](#restart-rule);
  - **templates:** a path under `resources/views/` (or that folder itself) makes the engine drop Blade's compiled views before building. Blade notices template edits by whole-second mtimes and can miss a template saved twice in one second; recompiling avoids that. **A driver must report template changes by path, or send `build`**, which also drops them. A `changed` message that leaves out a template edit can be answered with the previous version of that template.

  A later version may use the paths to skip work; send what really changed.
- **Batches:** the engine reads every complete line that has arrived, then acts on all of them together, with at most one build. Messages that arrive while a build runs are read together after it and get one follow-up build. A driver therefore receives one `BuildStarted` … `BuildFinished`/`BuildFailed` envelope per batch it was given, or fewer when batches were combined. It can treat every `FileWritten`/`FileDeleted` as the answer to everything it sent before the `BuildStarted`.
- In a batch, `shutdown` wins over everything else, then a restart, then a build.
- **Rejected lines** (not JSON, no `type`, another `v`, `changed` without a list of string `paths`) and messages of an unknown `type` are ignored with a note on stderr. A newer driver can send new message types to an older engine.
- **A failed build** (`BuildFailed`, for example a template broken mid-edit) does not end the process. The exception's class, message and location go to stderr. The next batch builds again.
- **End of input:** when stdin is closed, the process exits with 0.
- The exit code is always 0 (shutdown, end of input, restart). A non-zero exit code means the process crashed.

### Restart rule

These changes need a new process, because the running one has already read or loaded them. They answer with `RestartRequired` and exit:

- `config.yml` and `composer.lock` at the site root (a `config.yml` deeper in the site doesn't count);
- anything under the site's `vendor/`;
- the engine itself: its `src/`, the `flatblog` script and its `composer.json` and `composer.lock`. Symlinks are resolved, so an engine installed from a path repository is recognised by its real path too.

### Evolution

Input `v` follows the same rule as the output `v`: new message types and fields can appear without a version bump, and `v` changes only for a breaking change. An engine ignores messages with another `v`.

### Example

```
← {"v":1,"event":"Ready"}
→ {"v":1,"type":"build"}
← {"v":1,"event":"BuildStarted","strict":false,"dryRun":false,"clean":false}
← …
← {"v":1,"event":"BuildFinished","dryRun":false,"files":39,"written":39,"unchanged":0,"deleted":0,…}
→ {"v":1,"type":"changed","paths":["posts/News/second-update/content.md"]}
← {"v":1,"event":"BuildStarted","strict":false,"dryRun":false,"clean":false}
← …
← {"v":1,"event":"FileWritten","path":"blog/news/second-update/index.html"}
← {"v":1,"event":"FileUnchanged","path":"about/index.html"}
← …
← {"v":1,"event":"BuildFinished","dryRun":false,"files":39,"written":1,"unchanged":38,"deleted":0,…}
→ {"v":1,"type":"changed","paths":["config.yml"]}
← {"v":1,"event":"RestartRequired","paths":["config.yml"]}
  (exit 0)
```

### `--vite`

`watch --stdio` and `build` accept `--vite=dev` or `--vite=build` (the default). It only matters for templates that use `@vite(...)`: with `--vite=dev` and a hot file, they point at the Vite dev server; otherwise they use Vite's manifest. The Vite plugin runs `watch --stdio --vite=dev` in dev and `build --json --vite=build` after `vite build`. See [vite.md](vite.md).

### `build --changed`

`flatblog build --changed <path>…` is for external watchers (for example browserSync on Mix sites). It accepts the changed paths, site-relative or absolute, and combines with the other options, including `--json`. Today it does a normal full build; only files whose content changed are written. Paths without `--changed` are an error.

## Human output (without `--json`)

The same events also drive the console:

```
Building...
Build finished · 39 files · 0.05 s

 ! 1 site warning (2 occurrences)
 …
```

- On an interactive terminal, a live counter of rendered pages is drawn on stderr and cleared at the end. It is never drawn in CI or logs, or with `-q`.
- `-v` adds the engine/vendor deprecation list, plus a timing and file report:
  ```
   Timings: render 0.04 s · publish 0.00 s · total 0.05 s
   Files: 0 written · 39 unchanged · 0 deleted
  ```
- `-q` prints nothing.

## Implementation notes

- The dispatcher is a minimal PSR-14 implementation, `WackyStudio\Flatblog\Events\EventDispatcher`. It is wired as a shared service in `src/dependencies.php`. Every event implements `Events\BuildEvent` (`name()` and `payload()`), and `Reporting\JsonStream` serializes it.
- `Builders\BuildRunner` owns the envelope (`BuildStarted` … terminal event). `Reporting\Reporters` attaches the console or JSON listeners for one command run; attaching again replaces them.
- `Watch\WatchLoop` runs `watch --stdio`: `Watch\MessageReader` reads the batches, `Watch\RestartRule` decides about restarts, `Templates\CompiledViews` drops Blade's compiled views before template batches, and every build goes through the same `BuildRunner`.
