<?php
namespace WackyStudio\Flatblog\Events;

use Throwable;

/**
 * The build stopped and build/ was not changed. Ends the event stream of a build,
 * like BuildFinished; a build sends exactly one of the two.
 */
final class BuildFailed implements BuildEvent
{
    /** --strict found site issues. */
    const STRICT = 'strict';
    /** An exception stopped the build; it is still reported on stderr as before. */
    const EXCEPTION = 'exception';

    /**
     * @param string      $reason    strict or exception
     * @param string|null $exception The exception class, for reason exception.
     * @param int         $siteIssues Distinct site issues, for reason strict.
     */
    public function __construct(
        public readonly string $reason,
        public readonly string $message,
        public readonly ?string $exception = null,
        public readonly int $siteIssues = 0
    ) {
    }

    public static function strict(int $siteIssues): self
    {
        return new self(self::STRICT, sprintf(
            'Strict build failed: %d site %s. build/ was not changed.',
            $siteIssues,
            $siteIssues === 1 ? 'issue' : 'issues'
        ), null, $siteIssues);
    }

    public static function exception(Throwable $exception): self
    {
        return new self(self::EXCEPTION, $exception->getMessage(), get_class($exception));
    }

    public function name(): string
    {
        return 'BuildFailed';
    }

    public function payload(): array
    {
        $payload = ['reason' => $this->reason, 'message' => $this->message];

        if ($this->reason === self::EXCEPTION) {
            $payload['exception'] = $this->exception;
        } else {
            $payload['siteIssues'] = $this->siteIssues;
        }

        return $payload;
    }
}
