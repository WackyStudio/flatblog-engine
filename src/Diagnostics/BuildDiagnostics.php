<?php
namespace WackyStudio\Flatblog\Diagnostics;

/**
 * Collects PHP warnings, notices and deprecations raised while content is
 * parsed and templates are rendered, so they never end up in the output.
 *
 * The error handler returns true, which stops PHP from printing the message
 * and changes nothing else: execution continues exactly as it would have.
 * Exceptions and fatal errors are not touched.
 */
class BuildDiagnostics
{
    /**
     * @var string Site root, used to tell site files from engine and vendor files.
     */
    private $siteRoot;

    /**
     * @var string Where Blade writes compiled views.
     */
    private $compiledViewPath;

    /**
     * @var string|null The engine's own folder (the one that holds src/), so its
     *                  files are reported relative to it when it lives outside the site.
     */
    private $engineRoot;

    /**
     * @var string[] Pages or entities being built, innermost last.
     */
    private $building = [];

    /**
     * @var array[] Grouped entries, keyed by severity, message and location.
     */
    private $entries = [];

    /**
     * @var array<string, string|null> Compiled view => source template.
     */
    private $sourceTemplates = [];

    public function __construct(string $siteRoot, string $compiledViewPath, ?string $engineRoot = null)
    {
        $this->siteRoot = rtrim($siteRoot, '/');
        $this->compiledViewPath = rtrim($compiledViewPath, '/');
        $this->engineRoot = $engineRoot === null ? null : rtrim($engineRoot, '/');
    }

    /**
     * Forget everything collected, for the next build in the same process.
     */
    public function reset()
    {
        $this->building = [];
        $this->entries = [];
        $this->sourceTemplates = [];
    }

    /**
     * Run $work with the collecting error handler, recording $page as what is being built.
     */
    public function during(string $page, callable $work)
    {
        $this->building[] = $page;
        set_error_handler([$this, 'handle']);

        try {
            return $work();
        } finally {
            restore_error_handler();
            array_pop($this->building);
        }
    }

    /**
     * @internal The error handler installed by during().
     */
    public function handle(int $severity, string $message, string $file = '', int $line = 0): bool
    {
        // Silenced with @, or below error_reporting: let PHP ignore it as usual.
        if (!(error_reporting() & $severity)) {
            return false;
        }

        $template = $this->sourceTemplate($file);
        $location = $this->locationOf($file, $line);
        $key = $severity . "\0" . $message . "\0" . $location;

        if (!isset($this->entries[$key])) {
            $this->entries[$key] = [
                'severity' => $severity,
                'message' => $message,
                'location' => $location,
                'site' => $template !== null || $this->isSiteFile($file),
                'count' => 0,
                'pages' => [],
            ];
        }

        $this->entries[$key]['count']++;
        $page = end($this->building);

        if ($page !== false && !in_array($page, $this->entries[$key]['pages'], true)) {
            $this->entries[$key]['pages'][] = $page;
        }

        return true;
    }

    /**
     * Where an issue raised at $file:$line is reported: the source template for
     * a compiled view, otherwise `file:line` (see relative()). Also used by
     * `flatblog check` to place exceptions.
     */
    public function locationOf(string $file, int $line): string
    {
        return $this->sourceTemplate($file) ?? $this->relative($file) . ':' . $line;
    }

    /**
     * Record a warning the engine found itself, not one PHP raised: a dropped
     * duplicate image, a missing image codec. Grouped like PHP's warnings.
     *
     * @param string $location Site-relative, e.g. `config.yml` or an image's path.
     * @param bool   $site     True for an issue in the site (`--strict` fails on it),
     *                         false for one in the environment (a missing PHP extension).
     */
    public function warn(string $message, string $location, bool $site = true)
    {
        $key = E_USER_WARNING . "\0" . $message . "\0" . $location;

        if (!isset($this->entries[$key])) {
            $this->entries[$key] = [
                'severity' => E_USER_WARNING,
                'message' => $message,
                'location' => $location,
                'site' => $site,
                'count' => 0,
                'pages' => [],
            ];
        }

        $this->entries[$key]['count']++;
        $page = end($this->building);

        if ($page !== false && !in_array($page, $this->entries[$key]['pages'], true)) {
            $this->entries[$key]['pages'][] = $page;
        }
    }

    /**
     * @return array[] Each with severity, message, location, site (bool), count and pages, in the order first seen.
     */
    public function entries(): array
    {
        return array_values($this->entries);
    }

    /**
     * @return array[] The entries raised from site files (templates, content), see entries().
     */
    public function siteEntries(): array
    {
        return array_values(array_filter($this->entries, function ($entry) {
            return $entry['site'];
        }));
    }

    public function isClean(): bool
    {
        return $this->entries === [];
    }

    /**
     * Blade ends every compiled view with `<?php /**PATH <source> ENDPATH**\/ ?>`.
     */
    private function sourceTemplate(string $file)
    {
        if (strpos($file, $this->compiledViewPath . '/') !== 0) {
            return null;
        }

        if (!array_key_exists($file, $this->sourceTemplates)) {
            $compiled = is_file($file) ? file_get_contents($file) : '';
            $this->sourceTemplates[$file] = preg_match('#/\*\*PATH (.*) ENDPATH\*\*/ \?>\s*$#s', $compiled, $match)
                ? $this->relative($match[1])
                : null;
        }

        return $this->sourceTemplates[$file];
    }

    private function isSiteFile(string $file): bool
    {
        return strpos($file, $this->siteRoot . '/') === 0
            && strpos($file, $this->siteRoot . '/vendor/') !== 0;
    }

    /**
     * Site-relative inside the site. Engine code outside the site (a checkout or
     * path repository) is relative to the engine's folder, as it would be under
     * vendor/ in an installed site: `src/X.php`, `vendor/erusev/…`. Anything
     * else stays as PHP gave it.
     */
    private function relative(string $file): string
    {
        if (strpos($file, $this->siteRoot . '/') === 0) {
            return substr($file, strlen($this->siteRoot) + 1);
        }

        if ($this->engineRoot !== null && strpos($file, $this->engineRoot . '/') === 0) {
            return substr($file, strlen($this->engineRoot) + 1);
        }

        return $file;
    }
}
