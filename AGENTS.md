# flatblog-engine: agent guide

flatblog-engine is a pure-PHP CLI static site and blog generator. It turns Markdown, `settings.yml` and Blade templates into `build/`. About a dozen production sites depend on it.

Modernization work happens on the `modernize` branch and follows [docs/ROADMAP.md](docs/ROADMAP.md). **`master` is frozen**, because some sites install `dev-master`.

How sites use the engine (`config.yml`, `settings.yml`, templates, URLs, the CLI) is documented in [docs/README.md](docs/README.md). `CLAUDE.md` imports this file; edit the rules here.

## Environment (macOS, Herd)

```bash
HERD="$HOME/Library/Application Support/Herd/bin"   # php74 php80 … php86, composer
"$HERD/php83" "$HERD/composer" install                # quote: the path has a space
"$HERD/php83" vendor/bin/phpunit                      # also run on php84, php85 and php86
```

- Every worktree runs its own `composer install`. Never symlink or copy `vendor/` from another checkout, because the autoloader resolves to the wrong paths.
- The toolchain is PHP ^8.3 (the lock file is resolved for 8.3) with PHPUnit 12 (13 on newer PHP also works). `php83` is the newest PHP Netlify offers and the binding golden target; also check golden on `php85`. `php74` is only used for the 0.2.3 baseline engine.
- The system `php` is 8.5, and it stays that way because other projects depend on it. Always call versions explicitly through Herd: `"$HERD/php83"` … `"$HERD/php86"`. Never change Herd's global PHP version.
- macOS has no `timeout`. zsh `echo` mangles backslashes, so write files with heredocs.

## Invariants

These hold after every commit. Each one can be checked.

1. **Output is frozen.**
   - Refactor waves must produce an empty golden-master diff against the **latest reference** in `~/flatblog-golden/` (see the roadmap's Golden master section). That is currently `reference-wave5b` (12 sites + fixture).
   - Behaviour waves declare their expected diff in the PR, and Thomas approves it.
   - Baselines are never regenerated or edited.
2. **The site format is frozen.** That covers `config.yml` and `settings.yml` keys, the `file:`, `dir:` and `@import(...)` syntax, the folder layout and the output URLs. New behaviour must be opt-in, and its default must reproduce the old output.
   - One approved exception: from 2.0.0 (Wave 5b), CommonMark is the default Markdown parser. Its output is equivalent after HTML normalization, not byte-identical; `markdown: parsedown` in `config.yml` reproduces the old output exactly.
3. **Pure PHP, no Laravel framework.**
   - Not allowed: `app()`, `config()`, facades, service providers, Testbench.
   - Allowed only as plain libraries: `illuminate/collections`, and `illuminate/view` through `duncan3dc/blade`.
   - Check: `grep -rnE "\bapp\(|\bconfig\(|Facades|ServiceProvider" src` returns nothing.
4. **No static or global state.** No singletons and no static properties that hold state. This holds from Wave 1 on. Until then, `Config::$instance` is the known exception, and Wave 1 removes it.
   - Check: `grep -rnE "static (private|protected|public)? *\\$|(private|protected|public) static \\$" src` returns nothing.
5. **All wiring lives in `src/dependencies.php`.** Classes receive collaborators through their constructor and never build services themselves.
6. **All file I/O goes through Flysystem**, so tests can run on an in-memory or vfs adapter.
   - Existing exception: Blade reads `resources/views` and writes its compile cache to `temp/views-<engine version hash>/` directly.
   - Wave 9 exceptions: the CLI's `PathGuard` uses `realpath`, `file_exists` and `is_link` only to inspect paths before confining them to the site root; `add:images` reads source images through a read-only Flysystem rooted at `/`.
   - Any new exception, such as image tooling that needs local paths, must be named in a wave brief.
7. **Builders don't know about each other.** The `Builder` class owns their order.
8. **Tests stay green.** Every change comes with tests, and the full suite passes.
   - Match the surrounding code style (PSR-2, per `CONTRIBUTING.md`).
   - Don't reformat lines you didn't change.
9. **No new Composer dependency** unless the wave brief lists it.
10. **Old site templates and settings stay valid.** `LegacyBladeDirectives` keeps Blade 5.2's escaping and directive set. `LegacyYaml` keeps symfony/yaml 3.2's duplicate-key rule. `Filesystem\Listing` keeps Flysystem 1's `strcasecmp` listing order. Never remove or loosen them. Any new Blade directive (such as `@vite`) must be registered explicitly. Modern Blade can only come as a per-site opt-in.
11. **The engine never depends on Node.** `vite-plugin/` (from Wave 4c) is the only JavaScript. It talks to the engine only through the CLI and its NDJSON events, and is `export-ignore`d from Composer installs.

## Agent rules

- Stay inside your wave brief. List out-of-scope findings in your final report (one line each: `file:line` and what is wrong) instead of fixing them.
- Never merge, push, tag, or touch `master` or `modernize`. Work only on your own branch, in coherent commits.
- The real site repos named in the corpus file and everything under `~/flatblog-golden/` are **read-only**. The one exception is Wave 0, which creates the snapshots once. The harness builds only from copies.
- If a golden diff appears in a refactor wave, stop and report it. Never "fix" the baseline, and never change output to make it match.
- Known bugs that change output must be **kept** in refactor waves. The list is in the roadmap.
- When a brief is ambiguous, ask Thomas in the session. Don't guess.
- End with a short report: what changed, test output, golden-master result, and your out-of-scope findings.

## Golden master

`tools/golden/` arrives in Wave 0, and its README holds the exact commands. Until then, no refactor can be declared done.
