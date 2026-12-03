<?php
namespace WackyStudio\Flatblog\Images\Drivers;

use RuntimeException;
use Throwable;

/**
 * An image could not be decoded or encoded. The build goes on with the original.
 */
class ImageProcessingFailed extends RuntimeException
{
    /**
     * Run $work with PHP warnings kept out of the output (and the NDJSON
     * stream). GD reports harmless libpng warnings for images it decodes fine,
     * so warnings alone do not fail; a failure is a false return that $work
     * turns into an exception. The last warning is added to its message.
     */
    public static function guard(callable $work)
    {
        $warnings = [];

        set_error_handler(function (int $severity, string $message) use (&$warnings) {
            $warnings[] = $message;

            return true;
        });

        try {
            return $work();
        } catch (Throwable $exception) {
            $message = $exception->getMessage();

            if ($warnings !== []) {
                $message .= ' (' . end($warnings) . ')';
            }

            throw new self($message, 0, $exception);
        } finally {
            restore_error_handler();
        }
    }
}
