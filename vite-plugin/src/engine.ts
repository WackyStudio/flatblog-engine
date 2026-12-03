import { spawn as nodeSpawn, type ChildProcess, type SpawnOptions } from 'node:child_process';
import { BuildResult, EngineEvent, EnvelopeCollector, LineSplitter, parseEvent } from './protocol.js';

export type Spawn = (command: string, args: readonly string[], options: SpawnOptions) => ChildProcess;

export interface EngineCommand {
  /** The PHP binary. */
  php: string;
  /** The flatblog script, e.g. `<site>/vendor/bin/flatblog`. */
  bin: string;
  /** The site root, where the engine runs. */
  cwd: string;
  /** For tests. */
  spawn?: Spawn;
}

export interface EngineError {
  /** `boot`: the process ended before it was ready (or could not start); `crash`: it ended while running. */
  kind: 'boot' | 'crash';
  message: string;
  /** True when the engine stopped retrying; the next change starts it again. */
  stopped: boolean;
}

export interface WatchHandlers {
  onBuild(result: BuildResult): void;
  onError(error: EngineError): void;
  /** stderr of the engine, line by line, and lines on stdout that were not events. */
  onOutput(line: string): void;
  /** The engine restarted, after RestartRequired or a crash. */
  onRestart?(reason: 'restart-required' | 'crash'): void;
  /** Every event, for debugging. */
  onEvent?(event: EngineEvent): void;
}

export interface WatchOptions extends EngineCommand {
  /** Extra arguments for `watch --stdio`, e.g. `--vite=dev`. */
  args?: string[];
  /** Delays before restarting after the 1st, 2nd … crash in a row. */
  restartDelays?: number[];
}

type State = 'stopped' | 'starting' | 'ready' | 'closed';

const STDERR_TAIL = 4000;

/**
 * Drives one `flatblog watch --stdio` process (docs/protocol.md, Input).
 *
 * - On start, and after every restart, the first message is `build`: a full
 *   build that also catches whatever changed while no process was listening.
 * - RestartRequired: start a new process right away.
 * - A crash after Ready: restart with backoff; after as many crashes in a row
 *   as there are restart delays, stop until the next change.
 * - An exit before Ready (a boot error, such as a broken config.yml or vendor/,
 *   or no PHP): report it and stop until the next change, so a broken site
 *   never spins in a restart loop.
 */
export class WatchEngine {
  private child: ChildProcess | undefined;
  private state: State = 'stopped';
  private crashes = 0;
  private restartTimer: ReturnType<typeof setTimeout> | undefined;
  private closing: Promise<void> | undefined;
  private readonly restartDelays: number[];

  constructor(
    private readonly options: WatchOptions,
    private readonly handlers: WatchHandlers,
  ) {
    this.restartDelays = options.restartDelays ?? [100, 500, 1000, 2000, 5000];
  }

  get status(): State {
    return this.state;
  }

  start(): void {
    if (this.state === 'closed' || this.state === 'starting' || this.state === 'ready') {
      return;
    }
    this.spawn();
  }

  /**
   * Paths that changed, site-relative. While the process starts, they are
   * covered by the `build` it gets once ready; while it is stopped, this starts it.
   */
  changed(paths: string[]): void {
    if (paths.length === 0) {
      return;
    }
    if (this.state === 'ready') {
      this.write({ v: 1, type: 'changed', paths });
    } else if (this.state === 'stopped' && this.restartTimer === undefined) {
      this.spawn();
    }
  }

  close(timeout = 2000): Promise<void> {
    if (this.closing) {
      return this.closing;
    }
    this.state = 'closed';
    if (this.restartTimer !== undefined) {
      clearTimeout(this.restartTimer);
      this.restartTimer = undefined;
    }
    const child = this.child;
    if (!child || child.exitCode !== null || child.signalCode !== null) {
      return (this.closing = Promise.resolve());
    }

    this.closing = new Promise<void>((resolve) => {
      const kill = setTimeout(() => child.kill('SIGKILL'), timeout);
      child.once('close', () => {
        clearTimeout(kill);
        resolve();
      });
      this.write({ v: 1, type: 'shutdown' });
      child.stdin?.end();
    });
    return this.closing;
  }

  private spawn(): void {
    this.state = 'starting';
    let ready = false;
    let restartRequired = false;
    let ended = false;
    let stderrTail = '';
    const collector = new EnvelopeCollector();

    const spawn = this.options.spawn ?? (nodeSpawn as Spawn);
    let child: ChildProcess;
    try {
      child = spawn(this.options.php, [this.options.bin, 'watch', '--stdio', ...(this.options.args ?? [])], {
        cwd: this.options.cwd,
        stdio: ['pipe', 'pipe', 'pipe'],
        windowsHide: true,
      });
    } catch (error) {
      this.state = 'stopped';
      this.handlers.onError({ kind: 'boot', message: `Could not start flatblog: ${(error as Error).message}`, stopped: true });
      return;
    }
    this.child = child;

    const stdout = new LineSplitter((line) => {
      const event = parseEvent(line);
      if (!event) {
        this.handlers.onOutput(line);
        return;
      }
      this.handlers.onEvent?.(event);

      if (event.event === 'Ready') {
        ready = true;
        if (this.state === 'starting') {
          this.state = 'ready';
          this.write({ v: 1, type: 'build' });
        }
        return;
      }
      if (event.event === 'RestartRequired') {
        restartRequired = true;
        return;
      }
      const result = collector.push(event);
      if (result) {
        if (result.ok) {
          this.crashes = 0;
        }
        this.handlers.onBuild(result);
      }
    });
    const stderr = new LineSplitter((line) => {
      stderrTail = (stderrTail + line + '\n').slice(-STDERR_TAIL);
      this.handlers.onOutput(line);
    });

    child.stdout?.setEncoding('utf8');
    child.stdout?.on('data', (chunk: string) => stdout.push(chunk));
    child.stderr?.setEncoding('utf8');
    child.stderr?.on('data', (chunk: string) => stderr.push(chunk));
    // EPIPE when the process is gone: its exit is handled below.
    child.stdin?.on('error', () => undefined);

    const end = (code: number | null, signal: NodeJS.Signals | null, error?: Error) => {
      if (ended) {
        return;
      }
      ended = true;
      stdout.end();
      stderr.end();
      if (this.child === child) {
        this.child = undefined;
      }
      if (this.state === 'closed') {
        return;
      }

      if (restartRequired) {
        this.handlers.onRestart?.('restart-required');
        this.spawn();
        return;
      }

      const how = error ? error.message : signal ? `signal ${signal}` : `exit code ${code}`;
      const detail = stderrTail.trim() === '' ? '' : `\n${stderrTail.trim()}`;

      if (!ready) {
        this.state = 'stopped';
        this.handlers.onError({
          kind: 'boot',
          message: `flatblog watch ended before it was ready (${how}). It starts again on the next change.${detail}`,
          stopped: true,
        });
        return;
      }

      this.crashes++;
      const delay = this.restartDelays[this.crashes - 1];
      this.state = 'stopped';
      if (delay === undefined) {
        this.handlers.onError({
          kind: 'crash',
          message: `flatblog watch ended ${this.crashes} times in a row (${how}). It starts again on the next change.${detail}`,
          stopped: true,
        });
        this.crashes = 0;
        return;
      }
      this.handlers.onError({ kind: 'crash', message: `flatblog watch ended (${how}); restarting.${detail}`, stopped: false });
      this.restartTimer = setTimeout(() => {
        this.restartTimer = undefined;
        if (this.state === 'stopped') {
          this.handlers.onRestart?.('crash');
          this.spawn();
        }
      }, delay);
    };

    child.on('error', (error) => end(null, null, error));
    child.on('close', (code, signal) => end(code, signal));
  }

  private write(message: object): void {
    const stdin = this.child?.stdin;
    if (stdin && !stdin.destroyed && stdin.writable) {
      stdin.write(JSON.stringify(message) + '\n');
    }
  }
}

export interface RunBuildOptions extends EngineCommand {
  /** Arguments after `build`, e.g. `['--json', '--vite=build']`. `--json` is added when missing. */
  args?: string[];
  onOutput?(line: string): void;
}

/**
 * One full `flatblog build --json`, as `vite build` runs it.
 *
 * @throws when the engine can't start, the build fails or the process exits
 *         without finishing the build.
 */
export function runBuild(options: RunBuildOptions): Promise<BuildResult> {
  const args = options.args ?? [];
  const spawn = options.spawn ?? (nodeSpawn as Spawn);

  return new Promise<BuildResult>((resolve, reject) => {
    const collector = new EnvelopeCollector();
    let result: BuildResult | undefined;
    let stderrTail = '';
    let settled = false;

    const finish = (error?: Error) => {
      if (settled) {
        return;
      }
      settled = true;
      error ? reject(error) : resolve(result as BuildResult);
    };

    let child: ChildProcess;
    try {
      child = spawn(options.php, [options.bin, 'build', ...(args.includes('--json') ? args : ['--json', ...args])], {
        cwd: options.cwd,
        stdio: ['ignore', 'pipe', 'pipe'],
        windowsHide: true,
      });
    } catch (error) {
      finish(new Error(`Could not start flatblog: ${(error as Error).message}`));
      return;
    }

    const stdout = new LineSplitter((line) => {
      const event = parseEvent(line);
      if (!event) {
        options.onOutput?.(line);
        return;
      }
      result = collector.push(event) ?? result;
    });
    const stderr = new LineSplitter((line) => {
      stderrTail = (stderrTail + line + '\n').slice(-STDERR_TAIL);
      options.onOutput?.(line);
    });

    child.stdout?.setEncoding('utf8');
    child.stdout?.on('data', (chunk: string) => stdout.push(chunk));
    child.stderr?.setEncoding('utf8');
    child.stderr?.on('data', (chunk: string) => stderr.push(chunk));

    child.on('error', (error) => finish(new Error(`Could not start flatblog (${options.php}): ${error.message}`)));
    child.on('close', (code, signal) => {
      stdout.end();
      stderr.end();
      const detail = stderrTail.trim() === '' ? '' : `\n${stderrTail.trim()}`;
      if (result && !result.ok) {
        finish(new Error(`flatblog build failed: ${result.failure?.message ?? 'unknown error'}${detail}`));
      } else if (!result || code !== 0) {
        finish(new Error(`flatblog build ended without finishing (${signal ? `signal ${signal}` : `exit code ${code}`}).${detail}`));
      } else {
        finish();
      }
    });
  });
}
