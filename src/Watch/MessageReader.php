<?php
namespace WackyStudio\Flatblog\Watch;

/**
 * Reads the NDJSON messages a driver sends to `watch --stdio` (docs/protocol.md,
 * "Input"), one complete line at a time.
 *
 * read() waits for at least one line and then also takes every line that has
 * already arrived, so changes sent while a build ran come back as one batch.
 */
class MessageReader
{
    const CHUNK = 65536;

    /**
     * @var resource
     */
    private $stream;
    /**
     * @var string Received bytes that do not make a complete line yet.
     */
    private $buffer = '';
    /**
     * @var bool
     */
    private $closed = false;

    /**
     * @param resource $stream
     */
    public function __construct($stream)
    {
        $this->stream = $stream;
        stream_set_blocking($this->stream, false);
        // PHP's own read buffer would hide waiting bytes from stream_select().
        stream_set_read_buffer($this->stream, 0);
    }

    /**
     * Wait until at least one line has arrived or the stream is closed, then
     * return every complete line received so far.
     *
     * @return string[]|null The lines, without their line ends; null once the
     *                       stream is closed and no line is left.
     */
    public function read()
    {
        while (strpos($this->buffer, "\n") === false && !$this->closed) {
            $read = [$this->stream];
            $write = $except = null;

            if (@stream_select($read, $write, $except, null) === false) {
                // Interrupted by a signal; wait again.
                continue;
            }

            $this->fill();
        }

        $this->fill();

        $lines = $this->takeLines();

        if ($lines === [] && $this->closed) {
            return null;
        }

        return $lines;
    }

    /**
     * Take everything that can be read without waiting.
     */
    private function fill()
    {
        while (!$this->closed) {
            $chunk = fread($this->stream, self::CHUNK);

            if ($chunk === false || ($chunk === '' && feof($this->stream))) {
                $this->closed = true;

                return;
            }

            if ($chunk === '') {
                return;
            }

            $this->buffer .= $chunk;
        }
    }

    /**
     * @return string[]
     */
    private function takeLines(): array
    {
        if ($this->closed && $this->buffer !== '') {
            // The last line may lack its line end.
            $this->buffer .= "\n";
        }

        $end = strrpos($this->buffer, "\n");

        if ($end === false) {
            return [];
        }

        $lines = explode("\n", substr($this->buffer, 0, $end));
        $this->buffer = (string) substr($this->buffer, $end + 1);

        return array_values(array_filter(array_map(function ($line) {
            return rtrim($line, "\r");
        }, $lines), function ($line) {
            return trim($line) !== '';
        }));
    }
}
