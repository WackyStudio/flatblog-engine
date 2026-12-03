import path from 'node:path';

/** What the plugin watches by default, relative to the site root. */
export const DEFAULT_WATCH = ['pages', 'posts', 'resources/views', 'media', 'config.yml', 'composer.lock'];

/**
 * $file relative to $root with forward slashes, or undefined when it is outside.
 */
export function siteRelative(root: string, file: string): string | undefined {
  const relative = path.relative(root, path.resolve(root, file));
  if (relative === '' || relative.startsWith('..') || path.isAbsolute(relative)) {
    return undefined;
  }
  return relative.split(path.sep).join('/');
}

/**
 * Whether a site-relative path is, or is inside, one of $watched (site-relative
 * files or folders). Compares whole path segments, so `pages` doesn't match
 * `pages-old/x` and `build/media/x` never matches `media`.
 */
export function isWatched(relative: string, watched: readonly string[]): boolean {
  return watched.some((entry) => {
    const prefix = entry.replace(/\\/g, '/').replace(/^\.\//, '').replace(/\/+$/, '');
    return relative === prefix || relative.startsWith(prefix + '/');
  });
}
