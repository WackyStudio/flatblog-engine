# Vite: the `@vite` directive and `--vite`

Sites that build their CSS and JavaScript with Vite can let the engine write the asset tags. This is opt-in: a site that doesn't use `@vite(` in a template sees no change. The Vite side is the npm package `vite-plugin-flatblog` in [`vite-plugin/`](../vite-plugin/README.md).

## The directive

```blade
<head>
    @vite(['resources/assets/css/style.css', 'resources/assets/js/app.js'])
</head>
```

- Entries are paths as Vite knows them: relative to the Vite root (the site root), the keys of Vite's manifest. A leading `./` or `/` is ignored. One string, an array, or several arguments all work, and any PHP expression is allowed (`@vite($entries)`).
- **Build (manifest) mode** prints, per entry:
  - a CSS entry: `<link rel="stylesheet">`;
  - a JS entry: a stylesheet for every CSS file it imports and every CSS file its imported chunks import, a `<link rel="modulepreload">` for every chunk it imports (recursively), and its `<script type="module">`.
  
  Stylesheets come first, then preloads, then scripts, each file once. URLs are `base` + the manifest's `file`.
- **Dev mode** prints `<script type="module" src="<dev server>/@vite/client">`, then each entry from the dev server: a stylesheet link for CSS, a module script otherwise.
- Several tags go on separate lines, indented like the directive.
- **Problems are warnings, not crashes.** A missing or unreadable manifest, or an entry the manifest doesn't list, prints nothing for that entry and raises a build diagnostic: a *site* warning located in the template that used `@vite`. `--strict` fails on it.
- Only `@vite` **immediately followed by `(`** is the directive. Everything else stays text exactly as before, in particular the scaffold's hand-written `http://localhost:5173/@vite/client`, `@vite (…)` with a space, `@viteReactRefresh` and the escaped `@@vite(…)`. Every other directive keeps Blade 5.2's behaviour (`LegacyBladeDirectives`).
- The tags are worked out when a page renders, not when the template compiles, so a cached compiled view always follows the current mode, hot file and manifest.

## Which mode: `--vite`

| Command | `@vite` uses |
|---|---|
| `flatblog build` | the manifest |
| `flatblog build --vite=build` | the manifest |
| `flatblog build --vite=dev` | the dev server named in the hot file, if the hot file exists; otherwise the manifest |
| `flatblog watch --stdio` | the manifest |
| `flatblog watch --stdio --vite=dev` | as `build --vite=dev` (this is what the Vite plugin runs) |

Dev-server URLs need **both** `--vite=dev` **and** the hot file. A plain `flatblog build` (Netlify, a build script, a terminal) ignores the hot file, so a stale hot file left by a crashed dev server, or a dev server running in another terminal, can never put `localhost` URLs into `build/`. That matters most for sites that commit `build/`.

Any other `--vite` value is an error.

## `config.yml`

All keys are optional. The defaults match the scaffold's Vite setup.

```yaml
vite:
  # Vite's manifest, site-relative. Vite writes it with build.manifest: 'manifest.json' and outDir 'build'.
  manifest: build/manifest.json
  # URL prefix for the files in the manifest (Vite's `base`). Can be a full URL, e.g. a CDN.
  base: /
  # The file the Vite plugin writes the dev-server URL to, site-relative. Must match the plugin's hotFile option.
  hot-file: temp/hot
```

The keys are read only when a template uses `@vite(`, and only if `config.yml` exists. The hot file and the manifest are read through Flysystem, once per builder per build, so `watch --stdio` always sees the current ones.

`flatblog build --clean` applies the old extension rule once and deletes `build/manifest.json` with the other leftovers (it keeps js, css, fonts, svg and webmanifest). Run `vite build` afterwards, or use the plugin, whose builds never pass `--clean`.
