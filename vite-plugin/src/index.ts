import fs from 'node:fs';
import path from 'node:path';
import type { AddressInfo } from 'node:net';
import type { Logger, Plugin, ResolvedConfig, ViteDevServer } from 'vite';
import { Batcher } from './batcher.js';
import { runBuild, WatchEngine, type Spawn } from './engine.js';
import { DEFAULT_WATCH, isWatched, siteRelative } from './paths.js';
import type { BuildResult, Diagnostic } from './protocol.js';
import { reloadsFor, type ReloadPayload } from './reload.js';

export type { BuildResult, Diagnostic } from './protocol.js';
export type { ReloadPayload } from './reload.js';
export { reloadsFor } from './reload.js';

export interface FlatblogOptions {
  /** The PHP binary. Default: `$FLATBLOG_PHP`, else `php`. */
  php?: string;
  /** The flatblog script, relative to the site root. Default: `vendor/bin/flatblog`. */
  bin?: string;
  /** The site root, relative to Vite's root. Default: Vite's root. */
  root?: string;
  /**
   * Where the dev server's URL is written while `vite` runs, relative to the
   * site root. Must match `vite.hot-file` in config.yml. Default: `temp/hot`.
   */
  hotFile?: string;
  /**
   * Files and folders (site-relative) whose changes rebuild the site. Default:
   * `pages`, `posts`, `resources/views`, `media`, `config.yml`, `composer.lock`.
   */
  watch?: string[];
  /** Milliseconds to wait for more changes before building. Default: 50. */
  debounce?: number;
  /** Run `flatblog build` after `vite build`. Default: true. */
  build?: boolean;
  /** For tests: how processes are started. */
  spawn?: Spawn;
}

/** A finished dev build and the reloads it sent. */
export interface DevBuild {
  result: BuildResult;
  reloads: ReloadPayload[];
}

export interface FlatblogApi {
  /** Called after every build in dev mode. Returns a function that unsubscribes. */
  onBuild(listener: (build: DevBuild) => void): () => void;
}

/** Vite's default allowed CORS origins (localhost), plus Herd/Valet's `*.test` sites. */
const CORS_ORIGINS = [
  /^https?:\/\/(?:(?:[^:]+\.)?localhost|127\.0\.0\.1|\[::1\])(?::\d+)?$/,
  /^https?:\/\/[^/:]+\.test(?::\d+)?$/,
];

const PREFIX = '[flatblog]';

/** The plugin, with a typed `api` (Vite's own `Plugin['api']` is `any`). */
export type FlatblogPlugin = Omit<Plugin, 'api'> & { api: FlatblogApi };

export default function flatblog(options: FlatblogOptions = {}): FlatblogPlugin {
  let config: ResolvedConfig;
  let siteRoot = '';
  let wroteBundle = false;
  const listeners = new Set<(build: DevBuild) => void>();

  const php = () => options.php ?? process.env.FLATBLOG_PHP ?? 'php';
  const bin = () => path.resolve(siteRoot, options.bin ?? 'vendor/bin/flatblog');
  const hotFile = () => path.resolve(siteRoot, options.hotFile ?? 'temp/hot');
  const ignored = (file: string): boolean => {
    if (!siteRoot) {
      return false;
    }
    const relative = siteRelative(siteRoot, file);
    // The engine writes build/ (and Vite's outDir, when it is set elsewhere) and temp/. Watching
    // them would make Vite send its own reloads for build/**/*.html, under the wrong URLs.
    const outDir = siteRelative(siteRoot, path.resolve(config.root, config.build.outDir));
    return relative !== undefined && isWatched(relative, ['build', 'temp', 'vendor', ...(outDir ? [outDir] : [])]);
  };

  return {
    name: 'vite-plugin-flatblog',

    api: {
      onBuild(listener) {
        listeners.add(listener);
        return () => listeners.delete(listener);
      },
    },

    config(user, env) {
      return {
        build:
          env.command === 'build'
            ? {
                // Where the engine looks for assets (config.yml `vite.manifest`, default build/manifest.json).
                ...(user.build?.outDir === undefined ? { outDir: 'build' } : {}),
                ...(user.build?.manifest === undefined ? { manifest: 'manifest.json' } : {}),
                // build/ holds the site: never let Vite empty it.
                ...(user.build?.emptyOutDir === undefined ? { emptyOutDir: false } : {}),
              }
            : {},
        server: {
          watch: { ignored: [ignored] },
          ...(user.server?.cors === undefined ? { cors: { origin: CORS_ORIGINS } } : {}),
        },
      };
    },

    configResolved(resolved) {
      config = resolved;
      siteRoot = path.resolve(resolved.root, options.root ?? '.');
    },

    configureServer(server) {
      const logger = config.logger;
      const watched = options.watch ?? DEFAULT_WATCH;
      let overlay = false;
      let previous = new Set<string>();

      const engine = new WatchEngine(
        { php: php(), bin: bin(), cwd: siteRoot, args: ['--vite=dev'], spawn: options.spawn },
        {
          onBuild(result) {
            previous = reportDiagnostics(logger, result.diagnostics, previous);
            let reloads: ReloadPayload[] = [];

            if (result.ok) {
              reloads = reloadsFor([...result.written, ...result.deleted], { base: config.base });
              if (reloads.length > 0) {
                const ms = (result.finished?.timings as { totalMs?: number } | undefined)?.totalMs;
                logger.info(`${PREFIX} ${result.written.length} written, ${result.deleted.length} deleted${ms === undefined ? '' : ` in ${Math.round(ms)} ms`}`, { timestamp: true });
                reloads.forEach((payload) => server.ws.send(payload));
              } else if (overlay) {
                // Clears the error overlay (Vite's client reloads the page instead if no update came before).
                server.ws.send({ type: 'update', updates: [] });
              }
              overlay = false;
            } else {
              const message = `${PREFIX} build failed: ${result.failure?.message ?? 'unknown error'}`;
              logger.error(message, { timestamp: true });
              showError(server, message, result.failure?.exception);
              overlay = true;
            }

            listeners.forEach((listener) => listener({ result, reloads }));
          },
          onError(error) {
            logger.error(`${PREFIX} ${error.message}`, { timestamp: true });
            showError(server, `${PREFIX} ${error.message}`);
            overlay = true;
          },
          onOutput(line) {
            logger.warn(`${PREFIX} ${line}`);
          },
          onRestart(reason) {
            logger.info(`${PREFIX} restarting the engine (${reason === 'crash' ? 'it crashed' : 'config.yml, composer.lock or vendor/ changed'})`, { timestamp: true });
          },
        },
      );

      const batcher = new Batcher((paths) => engine.changed(paths), options.debounce ?? 50);

      server.watcher.add(watched.map((entry) => path.resolve(siteRoot, entry)));
      server.watcher.on('all', (_event: string, file: string) => {
        const relative = siteRelative(siteRoot, file);
        if (relative !== undefined && isWatched(relative, watched)) {
          batcher.add(relative);
        }
      });

      const hot = hotFile();
      let hotWritten = false;
      const removeHot = () => {
        if (hotWritten) {
          hotWritten = false;
          fs.rmSync(hot, { force: true });
        }
      };
      const signals: NodeJS.Signals[] = ['SIGINT', 'SIGTERM', 'SIGHUP'];
      const onSignal = (signal: NodeJS.Signals) => {
        removeHot();
        if (process.listenerCount(signal) === 1) {
          process.exit();
        }
      };
      const cleanup = async () => {
        batcher.cancel();
        removeHot();
        process.off('exit', removeHot);
        signals.forEach((signal) => process.off(signal, onSignal));
        await engine.close();
      };

      const start = (url: string | undefined) => {
        if (url !== undefined) {
          fs.mkdirSync(path.dirname(hot), { recursive: true });
          fs.writeFileSync(hot, url);
          hotWritten = true;
          process.on('exit', removeHot);
          signals.forEach((signal) => process.on(signal, onSignal));
        } else {
          logger.warn(`${PREFIX} no dev-server URL (middleware mode without server.origin): pages use the manifest.`);
        }
        // After the hot file: the first build already points at the dev server.
        engine.start();
      };

      if (server.httpServer) {
        server.httpServer.once('listening', () => {
          start(devServerUrl(config, server.httpServer?.address()));
        });
        server.httpServer.once('close', () => void cleanup());
      } else {
        start(config.server.origin ? trimSlash(config.server.origin) + trimSlash(config.base) : undefined);
      }

      // Vite closes plugins on restart and shutdown, also in middleware mode.
      const close = server.close.bind(server);
      server.close = async () => {
        await cleanup();
        return close();
      };
    },

    buildStart() {
      wroteBundle = false;
    },

    writeBundle() {
      wroteBundle = true;
    },

    async closeBundle() {
      // closeBundle also runs when the dev server closes, and after a failed bundle.
      if (config.command !== 'build' || config.build.ssr || !wroteBundle || options.build === false) {
        return;
      }
      wroteBundle = false;

      const logger = config.logger;
      const result = await runBuild({
        php: php(),
        bin: bin(),
        cwd: siteRoot,
        args: ['--json', '--vite=build'],
        spawn: options.spawn,
        onOutput: (line) => logger.warn(`${PREFIX} ${line}`),
      });
      reportDiagnostics(logger, result.diagnostics, new Set());
      const finished: Record<string, unknown> = result.finished ?? {};
      logger.info(`${PREFIX} built ${String(finished.files ?? '?')} files: ${result.written.length} written, ${result.deleted.length} deleted`);
    },
  };
}

/**
 * Logs the diagnostics that the previous build didn't have, so an unchanged
 * warning isn't repeated on every save.
 *
 * @returns the keys of this build's diagnostics.
 */
function reportDiagnostics(logger: Logger, diagnostics: Diagnostic[], previous: Set<string>): Set<string> {
  const keys = new Set<string>();
  for (const diagnostic of diagnostics) {
    const key = `${diagnostic.severity}\0${diagnostic.message}\0${diagnostic.location}`;
    keys.add(key);
    if (!previous.has(key)) {
      const pages = diagnostic.pages.length > 0 ? ` on ${diagnostic.pages.slice(0, 3).join(', ')}${diagnostic.pages.length > 3 ? ', …' : ''}` : '';
      logger.warn(`${PREFIX} ${diagnostic.origin} ${diagnostic.severity}: ${diagnostic.message} (${diagnostic.location}${pages})`);
    }
  }
  return keys;
}

function showError(server: ViteDevServer, message: string, exception?: string): void {
  server.ws.send({
    type: 'error',
    err: { message, stack: '', plugin: 'vite-plugin-flatblog', ...(exception ? { id: exception } : {}) },
  });
}

/**
 * The URL pages load dev assets from: `server.origin` if set, else the
 * address the server listens on, plus Vite's base.
 */
export function devServerUrl(config: ResolvedConfig, address: AddressInfo | string | null | undefined): string | undefined {
  const base = trimSlash(config.base);
  if (config.server.origin) {
    return trimSlash(config.server.origin) + base;
  }
  if (!address || typeof address === 'string') {
    return undefined;
  }
  const protocol = config.server.https ? 'https' : 'http';
  const configured = typeof config.server.host === 'string' && !['0.0.0.0', '::'].includes(config.server.host) ? config.server.host : undefined;
  const host =
    configured ??
    (['::', '::1', '0.0.0.0', '127.0.0.1'].includes(address.address)
      ? 'localhost'
      : address.family === 'IPv6' || address.address.includes(':')
        ? `[${address.address}]`
        : address.address);
  return `${protocol}://${host}:${address.port}${base}`;
}

function trimSlash(value: string): string {
  return value.replace(/\/+$/, '');
}
