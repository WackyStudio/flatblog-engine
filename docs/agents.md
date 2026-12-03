# Coding agents: `flatblog agents:init`

Coding agents (Claude Code, also in Claude Desktop's Code tab, Codex CLI and Desktop, Cursor and others) work on a site through its files and the `flatblog` CLI. `agents:init` gives a site the instructions they read first. There is no MCP server: an agent with a shell runs the CLI.

## Rules

- Run it in the site root (the folder with `config.yml`): `vendor/bin/flatblog agents:init`. Elsewhere it refuses with `not-a-site` and exit code 1.
- It writes three files:

| File | For | Contents |
|---|---|---|
| `AGENTS.md` | every agent (the cross-tool standard) | this site's URL scheme, templates and opt-ins read from `config.yml`; the folders; the commands; the safety rules |
| `CLAUDE.md` | Claude Code | `@AGENTS.md` (an import), so both stay in step |
| `.claude/skills/flatblog/SKILL.md` | Claude Code | a skill that triggers on work on pages, posts, settings, templates and images, and points to `AGENTS.md` and the docs index |

- **Existing files are kept.** A file that already exists with different content is reported `skipped`; one with the same content `unchanged`. `--force` replaces them (`overwritten`).
- The files link to the engine docs at `vendor/wackystudio/flatblog-engine/docs/`, so agents read the docs of the engine version the site actually installs.
- A `config.yml` that doesn't parse still gets the files, with a note to fix it first.
- `--json` prints one JSON document: `{"v":1,"command":"agents:init","ok":true,"files":[{"path":…,"status":…}],"hints":[…]}`, or `"ok":false` with an `error` (`code`, `message`, `hint`).

### The safety rules agents get

- `git status` before changing anything; `git status` and `git diff` after, so every change can be reviewed and undone.
- The CLI before hand edits for creating, deleting and adding images: it keeps paths inside the site and writes complete files.
- Destructive or bulk commands print a dry run first; agents repeat them with `--yes` only after the user agrees.
- `flatblog check` after every change. Never edit `build/`, `temp/` or `vendor/`. No commits or pushes unless asked.

## Examples

```
$ vendor/bin/flatblog agents:init
 written      AGENTS.md
 written      CLAUDE.md
 written      .claude/skills/flatblog/SKILL.md
```

A site that already has its own `CLAUDE.md`:

```
$ vendor/bin/flatblog agents:init
 unchanged    AGENTS.md
 skipped      CLAUDE.md
 unchanged    .claude/skills/flatblog/SKILL.md

 Kept existing CLAUDE.md. Run again with --force to replace it.

 Or add a line `@AGENTS.md` to your CLAUDE.md, so Claude Code reads AGENTS.md too.
```

## Gotchas

- The site summary in `AGENTS.md` is a snapshot of `config.yml`. After changing `posts.prefix`, templates or opt-ins, run `agents:init --force` (your own edits to these files are then replaced) or edit `AGENTS.md` by hand.
- Commit the three files, so every clone of the site has them.
- The engine repository has its own `AGENTS.md` with the rules for developing the engine; it is not copied into sites.
