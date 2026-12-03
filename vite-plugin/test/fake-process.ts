import { EventEmitter } from 'node:events';
import { PassThrough } from 'node:stream';
import type { ChildProcess } from 'node:child_process';
import type { Spawn } from '../src/engine.js';

/** A stand-in for `flatblog watch --stdio`, driven by the test. */
export class FakeProcess extends EventEmitter {
  stdin = new PassThrough();
  stdout = new PassThrough();
  stderr = new PassThrough();
  exitCode: number | null = null;
  signalCode: NodeJS.Signals | null = null;
  received: Array<Record<string, unknown>> = [];
  private input = '';

  constructor(readonly args: readonly string[]) {
    super();
    this.stdin.setEncoding('utf8');
    this.stdin.on('data', (chunk: string) => {
      this.input += chunk;
      let end: number;
      while ((end = this.input.indexOf('\n')) !== -1) {
        this.received.push(JSON.parse(this.input.slice(0, end)));
        this.input = this.input.slice(end + 1);
      }
    });
  }

  emitEvent(event: string, fields: Record<string, unknown> = {}): void {
    this.stdout.write(JSON.stringify({ v: 1, event, ...fields }) + '\n');
  }

  build(written: string[] = [], deleted: string[] = []): void {
    this.emitEvent('BuildStarted', { strict: false, dryRun: false, clean: false });
    written.forEach((path) => this.emitEvent('FileWritten', { path }));
    deleted.forEach((path) => this.emitEvent('FileDeleted', { path }));
    this.emitEvent('BuildFinished', { written: written.length, deleted: deleted.length, timings: { totalMs: 12.3 } });
  }

  exit(code: number | null, signal: NodeJS.Signals | null = null): void {
    this.exitCode = code;
    this.signalCode = signal;
    this.stdout.end();
    this.stderr.end();
    // Like Node: close after the streams have ended.
    setImmediate(() => this.emit('close', code, signal));
  }

  kill(signal: NodeJS.Signals = 'SIGTERM'): boolean {
    this.exit(null, signal);
    return true;
  }
}

export function fakeSpawn() {
  const processes: FakeProcess[] = [];
  const spawn: Spawn = (_command, args) => {
    const child = new FakeProcess(args);
    processes.push(child);
    return child as unknown as ChildProcess;
  };
  return { spawn, processes };
}

/** Lets streams and timers queued so far run. */
export function tick(ms = 0): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}
