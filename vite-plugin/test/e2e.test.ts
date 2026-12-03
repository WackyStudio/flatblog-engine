/**
 * End to end: the real engine (../flatblog) on a copy of tests/fixtures/vite-site,
 * driven by the plugin inside a real Vite dev server and a real `vite build`.
 *
 * PHP comes from $FLATBLOG_PHP, else Herd's php85, else `php` on the PATH.
 */
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, describe, expect, it } from 'vitest';
import { build, createLogger, createServer, type Plugin, type ViteDevServer } from 'vite';
import flatblog, { type DevBuild } from '../src/index.js';

const here = path.dirname(fileURLToPath(import.meta.url));
const engine = path.resolve(here, '../../flatblog');
const fixture = path.resolve(here, '../../tests/fixtures/vite-site');
const herd = path.join(os.homedir(), 'Library/Application Support/Herd/bin/php85');
const php = process.env.FLATBLOG_PHP ?? (fs.existsSync(herd) ? herd : 'php');

const INPUT = ['resources/assets/css/style.css', 'resources/assets/js/app.js', 'resources/assets/js/admin.js'];

let sites: string[] = [];
let servers: ViteDevServer[] = [];

function copySite(): string {
  const site = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'flatblog-vite-e2e-')));
  fs.cpSync(fixture, site, { recursive: true });
  fs.mkdirSync(path.join(site, 'temp'), { recursive: true });
  sites.push(site);
  return site;
}

function read(site: string, file: string): string {
  return fs.readFileSync(path.join(site, file), 'utf8');
}

afterEach(async () => {
  await Promise.all(servers.map((server) => server.close()));
  servers = [];
  sites.forEach((site) => fs.rmSync(site, { recursive: true, force: true }));
  sites = [];
});

describe('dev server', () => {
  async function startDev(site: string) {
    const plugin = flatblog({ php, bin: engine });
    const warnings: string[] = [];
    const logger = createLogger('silent');
    logger.warn = (message) => void warnings.push(message);
    const builds: DevBuild[] = [];
    const waiting: Array<(build: DevBuild) => void> = [];
    plugin.api.onBuild((devBuild) => {
      const waiter = waiting.shift();
      waiter ? waiter(devBuild) : builds.push(devBuild);
    });
    const nextBuild = () =>
      new Promise<DevBuild>((resolve) => {
        const ready = builds.shift();
        ready ? resolve(ready) : waiting.push(resolve);
      });

    let watcherReady!: Promise<void>;
    const readyPlugin: Plugin = {
      name: 'test:watcher-ready',
      configureServer(server) {
        watcherReady = new Promise((resolve) => server.watcher.once('ready', () => resolve()));
      },
    };

    const server = await createServer({
      root: site,
      configFile: false,
      customLogger: logger,
      plugins: [plugin, readyPlugin],
      server: { port: 0, host: 'localhost' },
    });
    servers.push(server);

    const sent: Array<{ type: string; path?: string }> = [];
    const send = server.ws.send.bind(server.ws) as (...args: unknown[]) => void;
    server.ws.send = ((...args: unknown[]) => {
      const payload = args[0] as { type: string; path?: string };
      if (typeof payload === 'object' && ['full-reload', 'update', 'error'].includes(payload.type)) {
        sent.push(payload);
      }
      send(...args);
    }) as typeof server.ws.send;

    await server.listen();
    await watcherReady;
    return { server, sent, nextBuild, warnings };
  }

  it('builds with dev URLs, rewrites only what an edit changes and reloads only that page', async () => {
    const site = copySite();
    const { server, sent, nextBuild } = await startDev(site);

    const first = await nextBuild();
    expect(first.result.ok).toBe(true);
    const port = (server.httpServer!.address() as { port: number }).port;
    const url = `http://localhost:${port}`;
    expect(read(site, 'temp/hot')).toBe(url);
    expect(read(site, 'build/index.html')).toContain(`<script type="module" src="${url}/@vite/client"></script>`);
    expect(read(site, 'build/blog/news/hello-world/index.html')).toContain(`<script type="module" src="${url}/resources/assets/js/app.js"></script>`);
    sent.length = 0;

    // A post body: its page only.
    fs.appendFileSync(path.join(site, 'posts/News/hello-world/content.md'), '\nAn edit.\n');
    const edit = await nextBuild();
    expect(edit.result.ok).toBe(true);
    expect(edit.result.written).toEqual(['blog/news/hello-world/index.html']);
    expect(edit.result.deleted).toEqual([]);
    expect(sent).toEqual([{ type: 'full-reload', path: '/blog/news/hello-world/index.html' }]);
    expect(read(site, 'build/blog/news/hello-world/index.html')).toContain('An edit.');
    sent.length = 0;

    // Saved again unchanged: a build that writes nothing, and no reload.
    const content = read(site, 'posts/News/second-post/content.md');
    fs.writeFileSync(path.join(site, 'posts/News/second-post/content.md'), content);
    const same = await nextBuild();
    expect(same.result.ok).toBe(true);
    expect(same.result.written).toEqual([]);
    expect(same.reloads).toEqual([]);
    expect(sent).toEqual([]);

    // A template used by one page.
    fs.appendFileSync(path.join(site, 'resources/views/page.blade.php'), '\n<!-- edited -->\n');
    const template = await nextBuild();
    expect(template.result.written).toEqual(['about/index.html']);
    expect(sent).toEqual([{ type: 'full-reload', path: '/about/index.html' }]);
    sent.length = 0;

    // A broken template: error overlay, build/ untouched; fixing it back clears the overlay.
    const page = read(site, 'resources/views/page.blade.php');
    fs.writeFileSync(path.join(site, 'resources/views/page.blade.php'), page + "\n@if(\n");
    const broken = await nextBuild();
    expect(broken.result.ok).toBe(false);
    expect(sent).toHaveLength(1);
    expect(sent[0].type).toBe('error');
    fs.writeFileSync(path.join(site, 'resources/views/page.blade.php'), page);
    const fixed = await nextBuild();
    expect(fixed.result.ok).toBe(true);
    expect(fixed.result.written).toEqual([]);
    expect(sent.slice(1)).toEqual([{ type: 'update', updates: [] }]);

    await server.close();
    expect(fs.existsSync(path.join(site, 'temp/hot'))).toBe(false);
  });

  it('logs new diagnostics once, as warnings', async () => {
    const site = copySite();
    const { nextBuild, warnings } = await startDev(site);
    await nextBuild();
    expect(warnings).toEqual([]);

    fs.appendFileSync(path.join(site, 'resources/views/page.blade.php'), '\n{{ $missing }}\n');
    await nextBuild();
    expect(warnings).toEqual(['[flatblog] site warning: Undefined variable $missing (resources/views/page.blade.php on about/)']);

    // Still there after the next build: not repeated.
    fs.appendFileSync(path.join(site, 'posts/News/hello-world/content.md'), '\nMore.\n');
    await nextBuild();
    expect(warnings).toHaveLength(1);
  });

  it('restarts the engine when config.yml changes', async () => {
    const site = copySite();
    const { sent, nextBuild } = await startDev(site);
    await nextBuild();
    sent.length = 0;

    fs.writeFileSync(path.join(site, 'config.yml'), read(site, 'config.yml').replace("site-name: 'Vite Fixture'", "site-name: 'Renamed'"));
    const rebuilt = await nextBuild();
    expect(rebuilt.result.ok).toBe(true);
    expect(rebuilt.result.written).toHaveLength(7);
    expect(read(site, 'build/index.html')).toContain('<title>Home | Renamed</title>');
    expect(sent).toHaveLength(7);
  });
});

describe('vite build', () => {
  it('runs a full flatblog build with manifest tags, ignoring a stale hot file', async () => {
    const site = copySite();
    fs.writeFileSync(path.join(site, 'temp/hot'), 'http://localhost:5173');
    fs.mkdirSync(path.join(site, 'build'), { recursive: true });
    fs.writeFileSync(path.join(site, 'build/robots.txt'), 'User-agent: *\n');

    await build({
      root: site,
      configFile: false,
      logLevel: 'silent',
      plugins: [flatblog({ php, bin: engine })],
      build: { rollupOptions: { input: INPUT.map((entry) => path.join(site, entry)) } },
    });

    const manifest = JSON.parse(read(site, 'build/manifest.json')) as Record<string, { file: string; css?: string[]; imports?: string[] }>;
    const app = manifest['resources/assets/js/app.js'];
    const shared = manifest[app.imports![0]];
    expect(app.css).toHaveLength(1);
    expect(shared.css).toHaveLength(1);

    const html = read(site, 'build/index.html');
    const tags = [
      `<link rel="stylesheet" href="/${manifest['resources/assets/css/style.css'].file}">`,
      `<link rel="stylesheet" href="/${app.css![0]}">`,
      `<link rel="stylesheet" href="/${shared.css![0]}">`,
      `<link rel="modulepreload" href="/${shared.file}">`,
      `<script type="module" src="/${app.file}"></script>`,
    ];
    expect(html).toContain(tags.join('\n    '));
    expect(app.file).toMatch(/^assets\/app-[\w-]+\.js$/);
    expect(html).not.toContain('<script type="module" src="http://localhost');
    expect(html).toContain('<!-- Literal text, not the directive: http://localhost:5173/@vite/client -->');
    for (const file of [app.file, shared.file, app.css![0]]) {
      expect(fs.existsSync(path.join(site, 'build', file))).toBe(true);
    }
    expect(read(site, 'build/robots.txt')).toBe('User-agent: *\n');
    expect(read(site, 'build/blog/news/second-post/index.html')).toContain(`<script type="module" src="/${app.file}"></script>`);
  });

  it('fails the Vite build when the engine build fails', async () => {
    const site = copySite();
    fs.appendFileSync(path.join(site, 'resources/views/page.blade.php'), '\n@if(\n');

    await expect(
      build({
        root: site,
        configFile: false,
        logLevel: 'silent',
        plugins: [flatblog({ php, bin: engine })],
        build: { rollupOptions: { input: INPUT.map((entry) => path.join(site, entry)) } },
      }),
    ).rejects.toThrow(/flatblog build failed/);
    expect(fs.existsSync(path.join(site, 'build/about/index.html'))).toBe(false);
  });
});
