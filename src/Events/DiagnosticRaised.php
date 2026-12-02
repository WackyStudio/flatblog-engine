<?php
namespace WackyStudio\Flatblog\Events;

/**
 * One distinct PHP warning, notice or deprecation collected while content was
 * parsed and templates rendered (see BuildDiagnostics). Sent once per distinct
 * issue, after rendering, with how often and on which pages it occurred.
 */
final class DiagnosticRaised implements BuildEvent
{
    /**
     * @param int      $severity PHP's E_* constant.
     * @param string   $location `resources/views/x.blade.php`, or `file:line` relative to the site root.
     * @param bool     $site     True when raised from site files (templates, content), false for engine/vendor code.
     * @param string[] $pages    The pages or entities being built when it occurred.
     */
    public function __construct(
        public readonly int $severity,
        public readonly string $message,
        public readonly string $location,
        public readonly bool $site,
        public readonly int $count,
        public readonly array $pages
    ) {
    }

    /**
     * @param array $entry An entry from BuildDiagnostics::entries().
     */
    public static function fromEntry(array $entry): self
    {
        return new self($entry['severity'], $entry['message'], $entry['location'], $entry['site'], $entry['count'], $entry['pages']);
    }

    /**
     * The shape of BuildDiagnostics::entries(), for DiagnosticsSummary.
     */
    public function entry(): array
    {
        return [
            'severity' => $this->severity,
            'message' => $this->message,
            'location' => $this->location,
            'site' => $this->site,
            'count' => $this->count,
            'pages' => $this->pages,
        ];
    }

    /**
     * deprecation, notice or warning.
     */
    public function severityName(): string
    {
        if (in_array($this->severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
            return 'deprecation';
        }

        return in_array($this->severity, [E_NOTICE, E_USER_NOTICE], true) ? 'notice' : 'warning';
    }

    public function name(): string
    {
        return 'DiagnosticRaised';
    }

    public function payload(): array
    {
        return [
            'severity' => $this->severityName(),
            'message' => $this->message,
            'location' => $this->location,
            'origin' => $this->site ? 'site' : 'engine',
            'count' => $this->count,
            'pages' => array_values($this->pages),
        ];
    }
}
