# flatblog-engine docs

flatblog turns a site folder (`config.yml`, `pages/`, `posts/`, `resources/views/`, `media/`) into static HTML in `build/`. Each file below covers one topic in under 150 lines: read only the one that answers your question. Rules come first, then examples, then gotchas.

| Question | File |
|---|---|
| Which keys go in `config.yml`, which are required, what are the defaults? | [config-yml.md](config-yml.md) |
| Which keys does a page or post `settings.yml` need? What happens to extra keys? | [settings-yml.md](settings-yml.md) |
| How do `file:`, `dir:` and `@import(...)` work? | [references.md](references.md) |
| Which variables does each template get? Which Blade directives work? | [templates.md](templates.md) |
| Which URL and output file does a page, post, category or list page get? | [urls.md](urls.md) |
| Where do images and `media/` files end up, and how do I reference them? | [images-and-media.md](images-and-media.md) |
| How do I resize images or make WebP/AVIF (`images:`)? | [images.md](images.md) |
| How is Markdown converted? CommonMark vs `markdown: parsedown`? | [markdown.md](markdown.md) |
| How do I use Vite (`@vite`, `--vite`, the plugin)? | [vite.md](vite.md) |
| Which commands exist (`build`, `watch`, `check`, `list`, `explain`, `schema`, `create:*`, `delete`, `add:images`), with which options? | [cli.md](cli.md) |
| What exactly does `--json` print for each command? | [cli-json.md](cli-json.md) |
| How do I set a site up for coding agents (`agents:init`, `AGENTS.md`, the Claude Code skill)? | [agents.md](agents.md) |
| What do the warnings after a build mean? `--strict`, `--dry-run`, what gets written or deleted? | [diagnostics.md](diagnostics.md) |
| What does this error or symptom mean? | [troubleshooting.md](troubleshooting.md) |
| How does a site move from 0.x to this release? | [upgrading.md](upgrading.md) |
| How do tools talk to `build --json` and `watch --stdio` (NDJSON)? For tool authors only. | [protocol.md](protocol.md) |
| How is the engine itself being modernised? For engine developers only. | [ROADMAP.md](ROADMAP.md) |

## A site at a glance

```
config.yml                     site settings            → config-yml.md
pages/<path>/settings.yml      one page per folder      → settings-yml.md, urls.md
posts/<category>/<post>/       one post per folder      → settings-yml.md, urls.md
  settings.yml, content.md, images/
resources/views/*.blade.php    templates                → templates.md
media/                         copied to build/media/   → images-and-media.md
build/                         output (never edit by hand)
temp/                          caches, safe to delete
```

Engine development rules are in [`AGENTS.md`](../AGENTS.md) at the repository root, not here.
