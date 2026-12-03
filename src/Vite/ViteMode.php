<?php
namespace WackyStudio\Flatblog\Vite;

use InvalidArgumentException;

/**
 * How `@vite(...)` finds the assets for this process, from `--vite=`.
 *
 * Dev-server URLs are only ever emitted in `dev` mode, which the Vite plugin
 * passes to `watch --stdio`. Without `--vite`, and with `--vite=build`, the
 * hot file is ignored and Vite's manifest is used, so a stale hot file or a dev
 * server running in another terminal can never leak into build/.
 */
class ViteMode
{
    const DEV = 'dev';
    const BUILD = 'build';

    /**
     * @var string
     */
    private $mode = self::BUILD;

    /**
     * @param string|null $mode `dev`, `build`, or null (the option was not given) for `build`.
     */
    public function set($mode)
    {
        if ($mode === null) {
            $mode = self::BUILD;
        }

        if (!in_array($mode, [self::DEV, self::BUILD], true)) {
            throw new InvalidArgumentException(sprintf('--vite must be "%s" or "%s", "%s" given.', self::DEV, self::BUILD, $mode));
        }

        $this->mode = $mode;
    }

    public function get(): string
    {
        return $this->mode;
    }

    /**
     * Whether a hot file may point `@vite(...)` at the dev server.
     */
    public function allowsDevServer(): bool
    {
        return $this->mode === self::DEV;
    }
}
