/**
 * The engine's NDJSON event stream (docs/protocol.md, version 1), as far as
 * the plugin needs it. Unknown events and fields are ignored, as the protocol
 * asks of consumers.
 */

export interface EngineEvent {
  v: number;
  event: string;
  [field: string]: unknown;
}

export interface Diagnostic {
  severity: 'warning' | 'notice' | 'deprecation';
  message: string;
  location: string;
  origin: 'site' | 'engine';
  count: number;
  pages: string[];
}

export interface BuildFailure {
  reason: 'strict' | 'exception' | string;
  message: string;
  exception?: string;
}

/** One build envelope, BuildStarted to BuildFinished or BuildFailed. */
export interface BuildResult {
  ok: boolean;
  /** Build-relative paths with a FileWritten event. */
  written: string[];
  /** Build-relative paths with a FileDeleted event. */
  deleted: string[];
  diagnostics: Diagnostic[];
  /** The BuildFinished event, when ok. */
  finished?: EngineEvent;
  /** When not ok. */
  failure?: BuildFailure;
}

/**
 * Splits a stream of text into lines. Feed it chunks decoded as UTF-8 (a
 * stream with setEncoding('utf8'), which keeps multi-byte characters whole).
 */
export class LineSplitter {
  private buffer = '';

  constructor(private readonly onLine: (line: string) => void) {}

  push(chunk: string): void {
    this.buffer += chunk;
    let end: number;
    while ((end = this.buffer.indexOf('\n')) !== -1) {
      const line = this.buffer.slice(0, end).replace(/\r$/, '');
      this.buffer = this.buffer.slice(end + 1);
      if (line !== '') {
        this.onLine(line);
      }
    }
  }

  /** The rest of the stream, when it ends without a newline. */
  end(): void {
    const rest = this.buffer;
    this.buffer = '';
    if (rest.trim() !== '') {
      this.onLine(rest);
    }
  }
}

export function parseEvent(line: string): EngineEvent | undefined {
  try {
    const value: unknown = JSON.parse(line);
    if (value !== null && typeof value === 'object' && typeof (value as EngineEvent).event === 'string') {
      return value as EngineEvent;
    }
  } catch {
    // Not an event: the caller reports it.
  }
  return undefined;
}

/**
 * Collects the events of one build envelope into a BuildResult.
 */
export class EnvelopeCollector {
  private current: BuildResult | undefined;

  /** @returns the finished build when $event ends one. */
  push(event: EngineEvent): BuildResult | undefined {
    switch (event.event) {
      case 'BuildStarted':
        this.current = { ok: false, written: [], deleted: [], diagnostics: [] };
        return undefined;
      case 'FileWritten':
        this.envelope().written.push(String(event.path));
        return undefined;
      case 'FileDeleted':
        this.envelope().deleted.push(String(event.path));
        return undefined;
      case 'DiagnosticRaised':
        this.envelope().diagnostics.push(event as unknown as Diagnostic);
        return undefined;
      case 'BuildFinished': {
        const result = this.envelope();
        this.current = undefined;
        return { ...result, ok: true, finished: event };
      }
      case 'BuildFailed': {
        const result = this.envelope();
        this.current = undefined;
        return {
          ...result,
          ok: false,
          failure: {
            reason: String(event.reason),
            message: String(event.message),
            ...(typeof event.exception === 'string' ? { exception: event.exception } : {}),
          },
        };
      }
      default:
        return undefined;
    }
  }

  private envelope(): BuildResult {
    // A terminal or file event without BuildStarted would break the protocol; be lenient.
    return (this.current ??= { ok: false, written: [], deleted: [], diagnostics: [] });
  }
}
