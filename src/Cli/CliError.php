<?php
namespace WackyStudio\Flatblog\Cli;

use RuntimeException;

/**
 * A refusal or usage error of a CLI command: a path outside the site, a file
 * that already exists, a pattern that matches nothing. Commands report it as
 * `{"ok": false, "error": {...}}` with --json, or as a short message, and exit 1.
 */
final class CliError extends RuntimeException
{
    /**
     * @param string      $reason A stable, kebab-case code, e.g. `unsafe-path`.
     * @param string|null $hint   What to do instead.
     */
    public function __construct(public readonly string $reason, string $message, public readonly ?string $hint = null)
    {
        parent::__construct($message);
    }

    public function toArray(): array
    {
        return ['code' => $this->reason, 'message' => $this->getMessage(), 'hint' => $this->hint];
    }
}
