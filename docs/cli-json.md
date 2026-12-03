# CLI JSON (`--json`), version 1

The answers of `check`, `list`, `explain`, `schema`, `create:page`, `create:post`, `delete` and `add:images` with `--json`. For the commands themselves see [cli.md](cli.md); for `build --json` and `watch --stdio`, [protocol.md](protocol.md).

## Rules

- **One document, one line** on stdout, UTF-8, not `\uXXXX`-escaped, ending in `\n`. Nothing else goes to stdout. PHP messages and uncaught errors go to stderr.
- **Every document** has `"v": 1`, `"command"` (the command name, e.g. `"create:post"`) and `"ok"` (bool), then the fields below.
- **Refusals:** `{"v":1,"command":"delete","ok":false,"error":{"code":"no-match","message":"…","hint":"…"}}`, exit 1. Codes: `unsafe-path`, `no-match`, `not-an-entry`, `exists`, `invalid-name`, `invalid-date`, `unknown-template`, `template-required`, `unknown-parent`, `unknown-category`, `unknown-schema`, `not-an-image`, `not-copied`, `missing-file`, `invalid-key`, `settings-edit`, `no-markdown`, `no-pages-folder`, `no-posts-folder`, and `exception` for anything unexpected.
- **Paths** are site-relative with forward slashes. Outputs include `build/` (`build/about/index.html`); URLs are site-absolute with a trailing slash (`/about/`, `/` for the front page).
- **Evolution:** as in protocol.md. New fields and codes can appear without a version bump; consumers must ignore what they don't know. `v` changes only when a field is removed, renamed or changes meaning.

## Diagnostics (`check`, and `check` inside other answers)

| Field | Type | |
|---|---|---|
| `severity` | `"error"` \| `"warning"` \| `"notice"` \| `"deprecation"` | errors stop a build |
| `code` | string | e.g. `post.missing-key`, `page.unknown-template`, `settings.missing-file`, `settings.yaml`, `config.schema`, `post.unknown-related`, `settings.missing-image`, `php.warning`, `build.warning`, `build.exception` |
| `message` | string | |
| `file` | string | site-relative; engine code outside the site is relative to the engine folder |
| `line` | int \| null | 1-based, when known |
| `location` | string | `file:line`, or `file` |
| `hint` | string | how to fix it |
| `origin` | `"site"` \| `"engine"` | engine issues are not the site's to fix and don't count |
| `count` | int | occurrences (render warnings), else 1 |
| `pages` | string[] | what was being built when it occurred (render warnings) |

## Answers

**`check`:** `strict` (bool), `errors` (int), `warnings` (int: site issues that are not errors), `engine` (int), `staged` (bool: the site was rendered in memory; false when errors stopped it first), `files` (int: what a build would produce, or null), `diagnostics` (array). `ok` is false exactly when the exit code is 1.

**`list`:** `pages`, `posts`, `categories`, each an array (empty when filtered out).

| Item | Fields |
|---|---|
| page | `type` `"page"`, `source` (folder), `url`, `output`, `template`, `title` (or null) |
| post | `type` `"post"`, `source`, `url`, `output`, `template`, `title`, `category`, `date` (`YYYY-MM-DD`), `slug` (folder name), `related` (slugs) |
| category | `type` `"category"`, `name`, `source` (folder), `url`, `output`, `template`, `posts` (int) |

**`explain`:** `path`, `kind` (`page`, `post`, `image`, `media`, `template`, `config`, `engine`, `folder`, `output` or `other`), `entry` (the page or post as in `list`, or null), `all` (bool: every output may change), `outputs` (each `output`, `url` or null, `reason`), `note` (string or null). Plus `view` for a template, `referencedBy` (settings files that use the image's URL) for an image, and `sources` (each `source` or null, `output`, `template` or null) for a `build/` path.

**`schema`** without a name: `schemas` with `config`, `page` and `post`. With a name, the schema itself is printed (pretty-printed, no envelope).

**`create:page`, `create:post`, `delete`, `add:images`:**

| Field | Type | |
|---|---|---|
| `dryRun` | bool | true: nothing was changed |
| `changes` | array | each `action` (`create`, `delete`, `copy`, `replace`, `unchanged`, `edit`), `path`, and for some a `detail`; `delete` adds `type` and `files` |
| `warnings` | string[] | e.g. relations or the front page a delete breaks, an image name another entry uses |
| `check` | object \| null | the `check` answer's fields (`errors` … `diagnostics`); null on a dry run |
| `git` | string[] \| null | `git status --short` lines for the site; null outside a repository and on a dry run |

Plus, per command: `entry` (`create:page`: `type`, `source`, `template`; `create:post`: `type`, `source`, `category`; `add:images`: the entry folder), `entries` (`delete`: every page and post removed, `type` and `path`), `images` (`add:images`: each `name`, `path`, `url`). `ok` is false when `check` found errors after the change (exit 1).

## Example

```
$ flatblog delete 'posts/News/*' --json
{"v":1,"command":"delete","ok":true,"dryRun":true,"entries":[{"type":"post","path":"posts/News/launch-day"},…],"changes":[{"action":"delete","path":"posts/News/launch-day","type":"post","files":7,"detail":"post, 7 files"},…,{"action":"delete","path":"posts/News","type":"category","files":0,"detail":"category folder left empty"}],"warnings":["posts/Tutorials/first-steps relates to launch-day; remove it from related: there, or its template gets null."],"check":null,"git":null}
```
