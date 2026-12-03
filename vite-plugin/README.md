# vite-plugin-flatblog

Vite plugin for [flatblog](../README.md) sites.

- **`vite` (dev):** a warm `flatblog watch --stdio` process rebuilds the site whenever content, templates, media or `config.yml` change. Only files whose content changed are written to `build/`, and the browser reloads only the pages that changed. Nothing changed, no reload.
- **`vite build`:** after Vite has written its assets and manifest, a full `flatblog build` writes the pages with the hashed asset tags.

The engine prints the asset tags with the `@vite` Blade directive ([docs/vite.md](../docs/vite.md)). The engine never needs Node; this package only drives its CLI (`docs/protocol.md`).

## Install

```bash
npm install --save-dev vite vite-plugin-flatblog
```

Requires Node 18+, Vite 5, 6 or 7 (tested with 6.4), and a flatblog engine with Wave 4c (`flatblog watch --stdio --vite=dev`).

The package is ESM only, so the Vite config must be ESM: `"type": "module"` in the site's `package.json` (the scaffold has it), or name the file `vite.config.mjs`.

## Use

`vite.config.js` for a site laid out like the flatblog scaffold:

```js
import { defineConfig } from 'vite';
import flatblog from 'vite-plugin-flatblog';

export default defineConfig({
  plugins: [flatblog()],
  build: {
    rollupOptions: {
      input: ['resources/assets/css/style.css', 'resources/assets/js/app.js'],
    },
  },
});
```

and in the base template, instead of the hand-written dev/production block:

```blade
<head>
    @vite(['resources/assets/css/style.css', 'resources/assets/js/app.js'])
</head>
```

Then `npm run dev` (`vite`) while working, and `npm run build` (`vite build`) to publish. The site itself is served as before (Herd, `php -S localhost:8000 -t build`, …); the dev server only serves the assets and the reload channel.

## Options

| Option | Default | |
|---|---|---|
| `php` | `$FLATBLOG_PHP`, else `php` | The PHP binary. A path with spaces is fine (no shell is used). |
| `bin` | `vendor/bin/flatblog` | The flatblog script, relative to the site root. |
| `root` | Vite's `root` | The site root, relative to Vite's root. |
| `hotFile` | `temp/hot` | Where the dev-server URL is written while `vite` runs. **Must match `vite.hot-file` in `config.yml`.** |
| `watch` | `pages`, `posts`, `resources/views`, `media`, `config.yml`, `composer.lock` | Site-relative files and folders whose changes rebuild the site. |
| `debounce` | `50` | Milliseconds to wait for more changes before building (batches stop after 500 ms of continuous changes). |
| `build` | `true` | Run `flatblog build` after `vite build`. |

### Vite settings the plugin defaults

Only when your config doesn't set them:

- `build.outDir: 'build'`, `build.manifest: 'manifest.json'`: the manifest lands in `build/manifest.json`, where the engine looks by default. If you change them, set `vite.manifest` in `config.yml` to match.
- `build.emptyOutDir: false`: `build/` holds the site (and files like `robots.txt`); Vite must never empty it.
- `server.cors`: Vite's default (localhost) plus `*.test` origins, so pages served by Herd or Valet can load the dev server's modules.
- `server.watch.ignored`: `build/`, `temp/` and `vendor/` are not watched. The engine writes there, and Vite's own reload for `build/**/*.html` would use the wrong URLs.

## How it works

### Dev

1. When the dev server listens, the plugin writes its URL (`server.origin`, or the listening address, plus `base`) to the hot file.
2. It starts `php vendor/bin/flatblog watch --stdio --vite=dev` and, once the engine is `Ready`, asks for a full build. Pages now load their assets from the dev server, with HMR for CSS and JS.
3. Changes under the watched paths are debounced, batched and sent as one `changed` message.
4. For each finished build, the `FileWritten`/`FileDeleted` paths decide the reload:
   - HTML pages written or deleted: one `full-reload` per page, for that page only (`/about/index.html` reloads `/about/`). Note that Vite's client treats the front page, `/index.html`, as "every page".
   - an image or media file written or deleted: one reload of every page, since any page may show it;
   - more than 20 pages, or a Vite `base` other than `/`: one reload of every page;
   - nothing written (or only the sitemap): nothing.
5. Diagnostics go to Vite's logger (as warnings), once while they persist: a warning that the previous build already had isn't repeated. A failed build (for example a template broken mid-edit) shows Vite's error overlay and leaves `build/` as it was; the next good build clears it.
6. `config.yml`, `composer.lock` or `vendor/` changes make the engine answer `RestartRequired`; the plugin starts a new process and builds.
7. If the engine crashes, it is restarted with backoff (0.1, 0.5, 1, 2, 5 s). If it still crashes after five restarts in a row, or if it exits before it is ready (a boot error such as a broken `config.yml` or a missing PHP), the plugin reports it and waits for the next change before trying again, so a broken site never spins in a restart loop.
8. When the dev server closes, the hot file is removed and the engine is shut down.

**`build/` after a dev session** still holds pages with dev-server URLs, until the next `vite build` (or `flatblog build`) rewrites them. Sites that commit `build/` must run `npm run build` before committing, as before. Even if the hot file is left behind by a crash, a plain build never uses it.

### Build

In `closeBundle`, after Vite has written its manifest, the plugin runs `php vendor/bin/flatblog build --json --vite=build`. Diagnostics are logged; an engine `BuildFailed` (or an engine that ends without finishing) fails `vite build`. SSR builds and failed bundles don't run it.

## Development

```bash
npm ci
npm test         # unit tests, and end-to-end against ../tests/fixtures/vite-site with the real engine
npm run build    # tsc → dist/ (ESM + .d.ts)
```

The end-to-end test needs PHP 8.4+ and the engine's `composer install`. It uses `$FLATBLOG_PHP`, else Herd's `php85`, else `php`.
