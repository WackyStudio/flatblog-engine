# CLI

Run every command in the site root, the folder with `config.yml`, `pages/` and `posts/`. `flatblog` with no command (or `flatblog commands`) lists them, and `flatblog help <command>` shows each one's options. The JSON shapes are in [cli-json.md](cli-json.md); `build --json` and `watch --stdio` are in [protocol.md](protocol.md).

## Rules

- **Every command has `--json`.** It prints exactly one JSON document on one line of stdout, with `"v": 1`, `"command"` and `"ok"`. Anything else goes to stderr. `build --json` is the exception: it streams events (protocol.md).
- **Exit codes:** 0 for success; 1 for a refusal, or when the site has errors afterwards. A refusal with `--json` is `{"ok": false, "error": {"code", "message", "hint"}}`.
- **Paths are site-relative** in arguments and output, with forward slashes. Arguments may also be absolute paths inside the site.
- **Every path is confined to the site.** `..` segments, absolute paths elsewhere and symlinks that lead out of the site are refused (`unsafe-path`) before anything is read or changed.
- **Read-only commands** never touch `build/` or the sources: `check`, `list`, `explain`, `schema`. `check` (and a build) write Blade's compile cache to `temp/`.
- **Commands that change the site** (`create:page`, `create:post`, `delete`, `add:images`) work through the same file layer as the build, never overwrite a file silently, and end with:
  1. `check` on the result;
  2. `git status --short` for the site, when it is in a git repository, so every change can be reviewed (`git diff`) and undone (`git restore`, `git clean`).
- **Destructive changes are a dry run by default.** `delete` always, and `add:images` when it would replace an image, print what they would do and change nothing. They act only with `--yes`.
- **Fix the source, not `build/`.** The next build overwrites `build/`. `explain build/<file>` names the source.

## Commands

| Command | What it does |
|---|---|
| `check [--strict]` | Validates config.yml and every settings.yml (schema, `file:`/`dir:`/`@import` references, views, dates, `related:`), then stages the build in memory. Every problem gets `file:line` and a fix hint. Exit 1 on errors; `--strict` also on site warnings. |
| `list [--pages] [--posts] [--category=<name>]` | Pages, posts and categories: source → URL → output file. |
| `explain <path>` | Which outputs a source file affects: a settings.yml, content file, image, view, `config.yml`, a `media/` file. For a `build/` path: which sources make it. |
| `schema [config\|page\|post]` | JSON Schema (draft 2020-12) for config.yml and settings.yml. With a name, just that schema, for an editor. |
| `create:page <name> [--template=] [--parent=] [--title=]` | `pages/[<parent>/]<slug>/settings.yml` (template, title, `content: file:content.md`) and `content.md`. Without `--template`: the parent's template, else the one most pages use. |
| `create:post <category> <name> [--title=] [--summary=] [--date=] [--featured]` | `posts/<category>/<slug>/` with every required key and `content.md`. An existing category folder is reused when its name or slug matches. |
| `delete <path\|glob>… [--yes]` | Removes whole page or post folders, with the pages nested inside and category folders left empty. |
| `add:images <entry> <files…> [--set=…] [--markdown] [--yes]` | Copies images into the entry's `images/` and references them (below). |
| `agents:init [--force]` | Writes the site's agent kit: `AGENTS.md`, `CLAUDE.md` and `.claude/skills/flatblog/SKILL.md`. See [agents.md](agents.md). |

### `add:images`

- `<entry>` is a page or post folder, or any path inside one. The files can be anywhere on disk. Only real images (JPEG, PNG, GIF, BMP, WebP, AVIF, SVG) with an extension the build copies are accepted.
- The new image's URL is `/images/<name>`, or `/images/<entry>/<name>` with `images: {nested: true}` (images.md).
- **References**:
  - A post's `image`, `thumbnail` and `header_image` that still hold `create:post`'s placeholders get the first image's URL.
  - `--set=<key>` sets a top-level setting to the first image's URL, and `--set=<key>=<file name>` sets it to that image's URL. Repeat it for more keys.
  - `--markdown` appends `![](<url>)` for every image to the entry's content file (`content: file:<name>.md`).
- Only a single top-level `key: value` line is changed. Comments, `@import(...)` lines and other keys stay as they are. A key that lives in an imported file is refused.

## Examples

```bash
flatblog check --json                          # before and after every change
flatblog list --posts --json                   # what exists, and where it is published
flatblog explain pages/about/settings.yml      # what a change will affect
flatblog create:post News "Launch day" --summary="We are live" --date=2024-05-01 --json
flatblog add:images posts/News/launch-day ~/Downloads/hero.jpg ~/Downloads/thumb.jpg --set=thumbnail=thumb.jpg --json
flatblog create:page "Prices" --parent=about --json
flatblog delete 'posts/*/*' --json             # dry run: what "remove all posts" would delete
flatblog delete 'posts/*/*' --yes --json       # really delete, then check and git status
flatblog schema config > config.schema.json    # for an editor's YAML support
```

`delete` arguments match entry folders and the folders above them, below `pages/` and `posts/`:

| Argument | Removes |
|---|---|
| `posts/News/launch-day` | that post |
| `posts/News` or `'posts/News/*'` | every post in News, then the empty News folder |
| `'posts/*/*'` | every post |
| `pages/about` | the page and every page nested in it |
| `posts`, `pages` | nothing: refused, with the glob to use instead |

## Gotchas

- **Quote globs** (`'posts/*/*'`). Without quotes the shell expands them first. That also works, but zsh stops with "no matches found" when nothing matches.
- **Every argument must match**, or `delete` deletes nothing. A file inside an entry (`posts/News/x/content.md`) is refused: delete removes whole entries only.
- **`check` exits 0 with warnings.** Use `--strict` in CI, or read `"warnings"` from the JSON. Diagnostics with `"origin": "engine"` come from engine or vendor code and are not counted.
- **`check` stops before staging** when config.yml or a settings.yml has an error (`"staged": false`). Fix the errors, then run it again to see template warnings.
- **Image URLs in settings are checked** (`settings.missing-image`): `/images/x.jpg` must be an image of some page or post, or already be in `build/`.
- **A new post's placeholders build fine** but say so on the page ("Create your post summary here..."). Replace them, and run `add:images` for its images.
- **`--parent` is a folder name**, anywhere under `pages/`, that holds a page at or below it: `about`, or `legal` for `pages/legal/privacy/`. An `images/` folder or a file is never a parent. When several folders share the name, the last in listing order wins.
- **`create:page` needs a view.** When no page exists to copy a template from and there is no `page` view, pass `--template`.
- **Dry runs** never run `check` or git: `"check"` and `"git"` are null.
- **`flatblog list`** used to be Symfony's command list. That is now `flatblog commands`.
- **Mutating commands report `git status` for the site folder only**, with paths relative to it. A site that is not in a repository gets `"git": null`.
