/**
 * Collects changed paths and hands them over as one batch once changes stop
 * for `delay` ms (editors save in several steps), or after `maxWait` ms of
 * changes that keep coming (a git checkout).
 */
export class Batcher {
  private paths = new Set<string>();
  private timer: ReturnType<typeof setTimeout> | undefined;
  private first = 0;

  constructor(
    private readonly flush: (paths: string[]) => void,
    private readonly delay = 50,
    private readonly maxWait = 500,
    private readonly now: () => number = Date.now,
  ) {}

  add(path: string): void {
    if (this.paths.size === 0) {
      this.first = this.now();
    }
    this.paths.add(path);

    if (this.timer !== undefined) {
      clearTimeout(this.timer);
    }
    const wait = Math.max(0, Math.min(this.delay, this.first + this.maxWait - this.now()));
    this.timer = setTimeout(() => this.flushNow(), wait);
  }

  flushNow(): void {
    if (this.timer !== undefined) {
      clearTimeout(this.timer);
      this.timer = undefined;
    }
    if (this.paths.size === 0) {
      return;
    }
    const paths = [...this.paths];
    this.paths.clear();
    this.flush(paths);
  }

  cancel(): void {
    if (this.timer !== undefined) {
      clearTimeout(this.timer);
      this.timer = undefined;
    }
    this.paths.clear();
  }
}
