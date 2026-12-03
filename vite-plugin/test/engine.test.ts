import { describe, expect, it } from 'vitest';
import { WatchEngine, runBuild, type EngineError } from '../src/engine.js';
import type { BuildResult } from '../src/protocol.js';
import { fakeSpawn, tick } from './fake-process.js';

function engine(restartDelays = [10, 20]) {
  const { spawn, processes } = fakeSpawn();
  const builds: BuildResult[] = [];
  const errors: EngineError[] = [];
  const output: string[] = [];
  const restarts: string[] = [];
  const watch = new WatchEngine(
    { php: 'php', bin: '/site/vendor/bin/flatblog', cwd: '/site', args: ['--vite=dev'], spawn, restartDelays },
    {
      onBuild: (result) => builds.push(result),
      onError: (error) => errors.push(error),
      onOutput: (line) => output.push(line),
      onRestart: (reason) => restarts.push(reason),
    },
  );
  return { watch, processes, builds, errors, output, restarts };
}

describe('WatchEngine', () => {
  it('starts watch --stdio with the given arguments and builds once ready', async () => {
    const { watch, processes, builds } = engine();
    watch.start();
    expect(processes).toHaveLength(1);
    expect(processes[0].args).toEqual(['/site/vendor/bin/flatblog', 'watch', '--stdio', '--vite=dev']);

    // Changes before Ready are covered by the first build.
    watch.changed(['posts/a/content.md']);
    processes[0].emitEvent('Ready');
    await tick();
    expect(processes[0].received).toEqual([{ v: 1, type: 'build' }]);

    processes[0].build(['index.html', 'images/a.png'], ['old/index.html']);
    await tick();
    expect(builds).toHaveLength(1);
    expect(builds[0]).toMatchObject({ ok: true, written: ['index.html', 'images/a.png'], deleted: ['old/index.html'] });

    watch.changed(['posts/a/content.md', 'resources/views/page.blade.php']);
    await tick();
    expect(processes[0].received[1]).toEqual({ v: 1, type: 'changed', paths: ['posts/a/content.md', 'resources/views/page.blade.php'] });
  });

  it('reports failed builds with their diagnostics and keeps running', async () => {
    const { watch, processes, builds, errors } = engine();
    watch.start();
    const child = processes[0];
    child.emitEvent('Ready');
    child.emitEvent('BuildStarted');
    child.emitEvent('DiagnosticRaised', { severity: 'warning', message: 'Undefined variable $x', location: 'resources/views/page.blade.php', origin: 'site', count: 1, pages: ['about/'] });
    child.emitEvent('BuildFailed', { reason: 'exception', message: 'syntax error', exception: 'ParseError' });
    child.stdout.write('{"v":1,"event":"BuildSta'); // split line
    child.stdout.write('rted"}\n{"v":1,"event":"BuildFinished"}\n');
    await tick();

    expect(builds.map((build) => build.ok)).toEqual([false, true]);
    expect(builds[0].failure).toEqual({ reason: 'exception', message: 'syntax error', exception: 'ParseError' });
    expect(builds[0].diagnostics[0].message).toBe('Undefined variable $x');
    expect(errors).toEqual([]);
    expect(watch.status).toBe('ready');
  });

  it('restarts right away after RestartRequired and builds again', async () => {
    const { watch, processes, restarts, errors } = engine();
    watch.start();
    processes[0].emitEvent('Ready');
    watch.changed(['config.yml']);
    processes[0].emitEvent('RestartRequired', { paths: ['config.yml'] });
    processes[0].exit(0);
    await tick();

    expect(restarts).toEqual(['restart-required']);
    expect(errors).toEqual([]);
    expect(processes).toHaveLength(2);
    processes[1].emitEvent('Ready');
    await tick();
    expect(processes[1].received).toEqual([{ v: 1, type: 'build' }]);
  });

  it('restarts after a crash with backoff, and stops after too many', async () => {
    const { watch, processes, errors, restarts } = engine([10, 20]);
    watch.start();
    processes[0].emitEvent('Ready');
    processes[0].stderr.write('PHP Fatal error: out of memory\n');
    processes[0].exit(255);
    await tick();
    expect(errors[0]).toMatchObject({ kind: 'crash', stopped: false });
    expect(errors[0].message).toContain('exit code 255');
    expect(errors[0].message).toContain('PHP Fatal error: out of memory');
    expect(processes).toHaveLength(1);

    await tick(15);
    expect(processes).toHaveLength(2);
    processes[1].emitEvent('Ready');
    processes[1].exit(null, 'SIGKILL');
    await tick(25);
    expect(processes).toHaveLength(3);
    processes[2].emitEvent('Ready');
    processes[2].exit(1);
    await tick(50);

    // Third crash in a row with two delays: stopped until the next change.
    expect(processes).toHaveLength(3);
    expect(errors.map((error) => error.stopped)).toEqual([false, false, true]);
    expect(restarts).toEqual(['crash', 'crash']);
    expect(watch.status).toBe('stopped');

    watch.changed(['pages/a/a.md']);
    expect(processes).toHaveLength(4);
  });

  it('a successful build resets the crash count', async () => {
    const { watch, processes, errors } = engine([10]);
    watch.start();
    processes[0].emitEvent('Ready');
    processes[0].exit(1);
    await tick(15);
    processes[1].emitEvent('Ready');
    processes[1].build();
    await tick();
    processes[1].exit(1);
    await tick(15);
    expect(errors.map((error) => error.stopped)).toEqual([false, false]);
    expect(processes).toHaveLength(3);
  });

  it('does not loop on a boot error and retries on the next change', async () => {
    const { watch, processes, errors } = engine();
    watch.start();
    processes[0].stderr.write('In Config.php line 12: config.yml is broken\n');
    processes[0].exit(1);
    await tick(50);

    expect(processes).toHaveLength(1);
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ kind: 'boot', stopped: true });
    expect(errors[0].message).toContain('config.yml is broken');

    watch.changed(['config.yml']);
    expect(processes).toHaveLength(2);
  });

  it('reports a spawn error (no PHP) as a boot error', async () => {
    const { watch, processes, errors } = engine();
    watch.start();
    processes[0].emit('error', Object.assign(new Error('spawn php ENOENT'), { code: 'ENOENT' }));
    processes[0].emit('close', -2, null);
    await tick();
    expect(errors).toHaveLength(1);
    expect(errors[0]).toMatchObject({ kind: 'boot', stopped: true });
    expect(errors[0].message).toContain('ENOENT');
  });

  it('close sends shutdown and does not restart', async () => {
    const { watch, processes, errors } = engine();
    watch.start();
    processes[0].emitEvent('Ready');
    await tick();
    processes[0].stdin.on('finish', () => processes[0].exit(0));
    await watch.close();
    expect(processes[0].received.at(-1)).toEqual({ v: 1, type: 'shutdown' });
    expect(errors).toEqual([]);
    watch.changed(['pages/x']);
    expect(processes).toHaveLength(1);
  });
});

describe('runBuild', () => {
  it('runs build --json and resolves with the build', async () => {
    const { spawn, processes } = fakeSpawn();
    const promise = runBuild({ php: 'php', bin: 'flatblog', cwd: '/site', args: ['--vite=build'], spawn });
    expect(processes[0].args).toEqual(['flatblog', 'build', '--json', '--vite=build']);
    processes[0].build(['index.html']);
    processes[0].exit(0);
    await expect(promise).resolves.toMatchObject({ ok: true, written: ['index.html'] });
  });

  it('rejects on BuildFailed, and on an exit without a finished build', async () => {
    const failed = fakeSpawn();
    const one = runBuild({ php: 'php', bin: 'flatblog', cwd: '/site', spawn: failed.spawn });
    failed.processes[0].emitEvent('BuildStarted');
    failed.processes[0].emitEvent('BuildFailed', { reason: 'strict', message: 'Strict build failed: 1 site issue.' });
    failed.processes[0].exit(1);
    await expect(one).rejects.toThrow('flatblog build failed: Strict build failed: 1 site issue.');

    const crashed = fakeSpawn();
    const two = runBuild({ php: 'php', bin: 'flatblog', cwd: '/site', spawn: crashed.spawn });
    crashed.processes[0].stderr.write('Fatal error\n');
    crashed.processes[0].exit(255);
    await expect(two).rejects.toThrow(/ended without finishing \(exit code 255\)\.\nFatal error/);
  });
});
