/**
 * Which browser reloads a build calls for, as Vite HMR payloads.
 *
 * Vite's client reloads a page for `{type: 'full-reload', path}` when `path`
 * ends in `.html` and is that page (`/about/index.html` for `/about/`), and
 * reloads every page for a `full-reload` without a path. Note that Vite's
 * client treats `path: '/index.html'` as "every page", so a change to the
 * front page reloads all open pages.
 */

export interface ReloadPayload {
  type: 'full-reload';
  path?: string;
}

export interface ReloadOptions {
  /** Vite's `base`. Page paths can only be targeted when it is `/`. */
  base: string;
  /** More changed pages than this reload every page with one message. */
  limit?: number;
}

/** Engine output that never needs a browser reload. */
const QUIET = /^sitemap\.(txt|xml)$/;

/**
 * @param changed Build-relative paths that were written or deleted.
 */
export function reloadsFor(changed: readonly string[], options: ReloadOptions): ReloadPayload[] {
  const pages = new Set<string>();
  let other = false;

  for (const file of changed) {
    if (file.endsWith('.html')) {
      pages.add('/' + file);
    } else if (!QUIET.test(file)) {
      // An image or media file: any page may show it.
      other = true;
    }
  }

  if (other || (pages.size > 0 && options.base !== '/') || pages.size > (options.limit ?? 20)) {
    return [{ type: 'full-reload' }];
  }

  return [...pages].map((page) => ({ type: 'full-reload', path: page }));
}
