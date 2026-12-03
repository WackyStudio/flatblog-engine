# Agent guide for this flatblog site

This site is built with flatblog (`wackystudio/flatblog-engine`): Markdown, `settings.yml` files and Blade templates become static HTML in `build/`. The engine's docs are in `vendor/wackystudio/flatblog-engine/docs/`. Start with its `README.md`, which says which file answers which question, and read only the file you need. Below, `docs/<file>` means `vendor/wackystudio/flatblog-engine/docs/<file>`.

## This site

{{site}}

`config.yml` is the source of truth. This summary was written by `flatblog agents:init`; run it again with `--force` after changing `config.yml`.

## Folders

| Path | What it is | Who edits it |
|---|---|---|
| `config.yml` | Site settings (`docs/config-yml.md`) | you |
| `pages/<path>/settings.yml` | One page per folder; the folder path is the URL | you |
| `posts/<category>/<post>/` | One post per folder: `settings.yml`, `content.md`, `images/` | you |
| `resources/views/` | Blade templates, Blade 5.2 subset (`docs/templates.md`) | you |
| `media/` | Files copied as they are to `/media/` | you |
| `build/` | The generated site | the build only |
| `temp/` | Caches, safe to delete | the build only |
| `vendor/` | The engine and other Composer packages | Composer only |

## Commands

Run every command from the site root as `vendor/bin/flatblog <command>`. Most commands take `--json` for machine-readable output; which ones, and its exact shape, are in `docs/cli.md` and `docs/cli-json.md`.

| Command | Use it to |
|---|---|
| `build` | Build the site into `build/`. Read the warning summary at the end. |
| `check` | Validate everything without writing `build/`. Run it after every change. |
| `list` | See every page, post and category: source → URL → output file. |
| `explain <path>` | See which outputs a source file affects. |
| `schema` | Get the JSON Schema for `config.yml` and `settings.yml`. |
| `create:page <name> [--template=] [--parent=]` | Add a page with a valid `settings.yml`. |
| `create:post <category> <name>` | Add a post with every required key. |
| `delete <path or glob>` | Remove pages or posts. Dry run first, then `--yes`. |
| `add:images <entry> <files…>` | Copy images into an entry's `images/` and reference them. |
| `watch --stdio` | Rebuild on request; the Vite plugin runs it. Not for manual use. |

## Rules for agents

1. Run `git status` before you change anything, so you know what was already uncommitted.
2. Prefer the commands above to hand edits for creating, deleting and adding images. They keep every path inside the site and write complete files.
3. Destructive or bulk commands (`delete`, changes to many entries) first print a dry run. Show it to the user and repeat the command with `--yes` only after they agree.
4. After every change, run `vendor/bin/flatblog check` and fix what it reports. Then show `git status` and `git diff` so the change can be reviewed and undone.
5. Never edit `build/`, `temp/` or `vendor/` by hand. Run `build --clean` only when asked.
6. A post's `settings.yml` needs all twelve required keys, and dates must be quoted (`date: '2024-03-01'`). Keys beyond the documented ones are dropped (`docs/settings-yml.md`).
7. Any `settings.yml` value containing `file:` or `dir:` is a file reference, even inside a sentence (`docs/references.md`).
8. Folder names are URLs. Renaming a folder moves its page; search templates and Markdown for links to the old URL (`docs/urls.md`).
9. Commit or push only when the user asks.
