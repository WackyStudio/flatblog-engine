# Build event protocol (`--json`), version 1

`flatblog build --json` reports the build as a stream of events instead of human output. Each event is one line of JSON on stdout (NDJSON). The stream is the language-neutral API for tools that drive the engine: the Vite plugin (`vite-plugin-flatblog`, Wave 4c) and, later, `flatblog watch --stdio` (Wave 4b), which will answer every batch of changes with the same events.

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
  - Paths use forward slashes and are never absolute. The one exception is a diagnostic `location` in engine or vendor code (see below).
  - `source` is relative to the site root, for example `posts/News/launch-day`.
  - `path` is relative to `build/`, for example `blog/news/launch-day/index.html`.
  - `url` is the site-absolute URL with a trailing slash. The front page is `/`.
- **Text** is UTF-8 and is not escaped as `\uXXXX`. Invalid UTF-8 bytes from PHP messages are replaced with U+FFFD, so every line always parses.

### Evolution

- Consumers **must ignore** event names and fields they don't know. New events and new fields can appear without a version bump.
- `v` changes only for a breaking change: a field removed, renamed, or given a different meaning, or the ordering rules above changed.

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

An image was staged for build/. Images are copied unchanged today, and Wave 7 may transform them. Duplicate basenames are skipped, which is a known bug, so only the image that wins is reported.

| Field | Type | |
|---|---|---|
| `source` | string | site-relative |
| `path` | string | build-relative, e.g. `images/launch.png` |

### `DiagnosticRaised`

This is a PHP warning, notice or deprecation that was collected while content was parsed and templates were rendered, and kept out of the HTML. Each distinct issue (severity, message and location) is sent **once, after rendering**, with how often it occurred. The human summary is built from these events.

| Field | Type | |
|---|---|---|
| `severity` | `"warning"` \| `"notice"` \| `"deprecation"` | |
| `message` | string | PHP's message |
| `location` | string | `resources/views/x.blade.php` for a template; `file:line` otherwise, site-relative inside the site, absolute for engine/vendor code outside it |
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
{"v":1,"event":"DiagnosticRaised","severity":"warning","message":"Trying to access array offset on null","location":"/…/vendor/erusev/parsedown-extra/ParsedownExtra.php:241","origin":"engine","count":6,"pages":["pages/home"]}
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
- `Builders\BuildRunner` owns the envelope (`BuildStarted` … terminal event). `Reporting\Reporters` attaches the console or JSON listeners for one command run.
