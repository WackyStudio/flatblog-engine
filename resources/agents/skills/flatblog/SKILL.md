---
name: flatblog
description: Work on this flatblog static site. Use when creating, editing, moving or deleting pages or posts, changing settings.yml or config.yml, editing Blade templates in resources/views, adding images or media, or when a flatblog build or check reports a problem.
---

# Working on this flatblog site

1. Read `AGENTS.md` in the site root: the site's folders, the `vendor/bin/flatblog` commands and the safety rules.
2. Open `vendor/wackystudio/flatblog-engine/docs/README.md`, find the question you have, and read only the file it names. The docs state every rule for `config.yml`, `settings.yml`, references, templates, URLs, images and Markdown.
3. Work in this order:
   - `git status`
   - make the change, preferring the CLI (`create:page`, `create:post`, `delete`, `add:images`) to hand edits
   - `vendor/bin/flatblog check --json` and fix every diagnostic
   - `git status` and `git diff`, so the user can review the change
4. `delete` and other bulk changes print a dry run first. Ask the user before repeating them with `--yes`.
