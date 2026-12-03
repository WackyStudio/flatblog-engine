import { afterEach, describe, expect, it, vi } from 'vitest';
import { Batcher } from '../src/batcher.js';
import { isWatched, siteRelative, DEFAULT_WATCH } from '../src/paths.js';
import { reloadsFor } from '../src/reload.js';
import { EnvelopeCollector, LineSplitter } from '../src/protocol.js';

describe('reloadsFor', () => {
  it('reloads only the pages written or deleted', () => {
    expect(reloadsFor(['blog/news/a/index.html', 'blog/index.html', 'old/index.html'], { base: '/' })).toEqual([
      { type: 'full-reload', path: '/blog/news/a/index.html' },
      { type: 'full-reload', path: '/blog/index.html' },
      { type: 'full-reload', path: '/old/index.html' },
    ]);
  });

  it('sends nothing when nothing changed, or only the sitemap', () => {
    expect(reloadsFor([], { base: '/' })).toEqual([]);
    expect(reloadsFor(['sitemap.txt', 'sitemap.xml'], { base: '/' })).toEqual([]);
  });

  it('reloads every page for images and media, many pages, or another base', () => {
    const all = [{ type: 'full-reload' }];
    expect(reloadsFor(['images/a.png'], { base: '/' })).toEqual(all);
    expect(reloadsFor(['media/brochure.pdf', 'about/index.html'], { base: '/' })).toEqual(all);
    expect(reloadsFor(['about/index.html'], { base: '/build/' })).toEqual(all);
    expect(reloadsFor(Array.from({ length: 21 }, (_, i) => `p${i}/index.html`), { base: '/' })).toEqual(all);
    expect(reloadsFor(Array.from({ length: 3 }, (_, i) => `p${i}/index.html`), { base: '/', limit: 2 })).toEqual(all);
  });
});

describe('paths', () => {
  it('matches watched files and folders by whole segments', () => {
    expect(isWatched('posts/News/a/content.md', DEFAULT_WATCH)).toBe(true);
    expect(isWatched('resources/views/page.blade.php', DEFAULT_WATCH)).toBe(true);
    expect(isWatched('resources/views', DEFAULT_WATCH)).toBe(true);
    expect(isWatched('config.yml', DEFAULT_WATCH)).toBe(true);
    expect(isWatched('media/logo.svg', DEFAULT_WATCH)).toBe(true);

    expect(isWatched('build/media/logo.svg', DEFAULT_WATCH)).toBe(false);
    expect(isWatched('pages-old/a.md', DEFAULT_WATCH)).toBe(false);
    expect(isWatched('resources/assets/js/app.js', DEFAULT_WATCH)).toBe(false);
    expect(isWatched('temp/hot', DEFAULT_WATCH)).toBe(false);
    expect(isWatched('posts/config.yml', ['config.yml'])).toBe(false);
    expect(isWatched('content/a.md', ['./content/'])).toBe(true);
  });

  it('makes paths site-relative', () => {
    expect(siteRelative('/site', '/site/posts/a b/c.md')).toBe('posts/a b/c.md');
    expect(siteRelative('/site', 'pages/x')).toBe('pages/x');
    expect(siteRelative('/site', '/site')).toBeUndefined();
    expect(siteRelative('/site', '/other/x')).toBeUndefined();
    expect(siteRelative('/site', '/site-old/x')).toBeUndefined();
  });
});

describe('Batcher', () => {
  afterEach(() => {
    vi.useRealTimers();
  });

  it('batches changes until they stop, without duplicates', () => {
    vi.useFakeTimers();
    const batches: string[][] = [];
    const batcher = new Batcher((paths) => batches.push(paths), 50, 500, () => Date.now());

    batcher.add('posts/a/content.md');
    vi.advanceTimersByTime(30);
    batcher.add('posts/a/content.md');
    batcher.add('posts/a/settings.yml');
    vi.advanceTimersByTime(49);
    expect(batches).toEqual([]);
    vi.advanceTimersByTime(1);
    expect(batches).toEqual([['posts/a/content.md', 'posts/a/settings.yml']]);

    batcher.add('pages/b/b.md');
    vi.advanceTimersByTime(50);
    expect(batches).toHaveLength(2);
  });

  it('flushes after maxWait while changes keep coming', () => {
    vi.useFakeTimers();
    const batches: string[][] = [];
    const batcher = new Batcher((paths) => batches.push(paths), 50, 200, () => Date.now());

    for (let i = 0; i < 10; i++) {
      batcher.add(`posts/${i}`);
      vi.advanceTimersByTime(40);
    }
    expect(batches.length).toBeGreaterThanOrEqual(1);
    expect(batches[0].length).toBeLessThanOrEqual(6);
    batcher.cancel();
  });

  it('cancel drops what is pending', () => {
    vi.useFakeTimers();
    const batches: string[][] = [];
    const batcher = new Batcher((paths) => batches.push(paths));
    batcher.add('x');
    batcher.cancel();
    vi.advanceTimersByTime(1000);
    expect(batches).toEqual([]);
  });
});

describe('protocol', () => {
  it('splits lines across chunks, keeping multi-byte text whole', () => {
    const lines: string[] = [];
    const splitter = new LineSplitter((line) => lines.push(line));
    splitter.push('{"a":"æb');
    splitter.push('ler"}\r\n\n{"b":1}\n{"c"');
    splitter.end();
    splitter.push(':2}');
    splitter.end();
    expect(lines).toEqual(['{"a":"æbler"}', '{"b":1}', '{"c"', ':2}']);
  });

  it('collects an envelope and ignores unknown events', () => {
    const collector = new EnvelopeCollector();
    expect(collector.push({ v: 1, event: 'BuildStarted' })).toBeUndefined();
    collector.push({ v: 1, event: 'FileWritten', path: 'a/index.html' });
    collector.push({ v: 1, event: 'FileUnchanged', path: 'b/index.html' });
    collector.push({ v: 1, event: 'SomethingNew', path: 'c' });
    const result = collector.push({ v: 1, event: 'BuildFinished', files: 2 });
    expect(result).toMatchObject({ ok: true, written: ['a/index.html'], deleted: [], diagnostics: [] });
  });
});
