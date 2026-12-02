<?php
namespace WackyStudio\Flatblog\FileWriters;

use League\Flysystem\Filesystem;
use League\Flysystem\UnableToRetrieveMetadata;
use Psr\EventDispatcher\EventDispatcherInterface;
use WackyStudio\Flatblog\Events\FileDeleted;
use WackyStudio\Flatblog\Events\FileUnchanged;
use WackyStudio\Flatblog\Events\FileWritten;
use WackyStudio\Flatblog\Filesystem\Listing;
use WackyStudio\Flatblog\Output\BuildOutput;
use WackyStudio\Flatblog\Output\SourceFile;

/**
 * Publishes a staged build into build/, touching only what the engine owns.
 *
 * - A staged file is written only when build/ has no file there or its content differs.
 *   Unchanged files are left alone and keep their mtime.
 * - A file is deleted only when the previous build wrote it (it is in the manifest),
 *   this build no longer produces it, and it still holds what the engine wrote.
 * - Without a manifest nothing is deleted. A fresh clone never has temp/.
 * - The manifest (path => hash of what was written) is saved last.
 *
 * Hashes are xxh128 (manifest version 2): sha256 of every source image cost up
 * to a second per build on image-heavy sites, and the hash only has to notice
 * changes, not resist attacks. A version 1 manifest (sha256) from an earlier
 * build is still read, so the first build after upgrading deletes stale files too.
 *
 * The manifest also records each file's size and mtime (`stat`). When build/
 * still has a file with the recorded size and mtime and the new content hashes
 * to the recorded hash, the file is not read again. A file changed by another
 * tool gets a new mtime (or size) and is compared by content as before. A stat
 * is only recorded for an mtime older than the second publishing started
 * in: mtimes have whole seconds, so a later change in that same second could
 * keep both size and mtime.
 */
class BuildFileWriter
{
    const BUILD_DIRECTORY = 'build';
    const MANIFEST = 'temp/build-manifest.json';
    const MANIFEST_VERSION = 2;
    const HASH = 'xxh128';
    const LEGACY_HASH = 'sha256';

    /**
     * Extensions the engine before Wave 6 never deleted. Used only by --clean.
     */
    const LEGACY_KEPT_EXTENSIONS = ['js', 'css', 'eot', 'svg', 'ttf', 'woff', 'woff2', 'webmanifest'];

    /**
     * @var Filesystem
     */
    private $filesystem;
    /**
     * @var EventDispatcherInterface|null
     */
    private $events;

    public function __construct(Filesystem $filesystem, ?EventDispatcherInterface $events = null)
    {
        $this->filesystem = $filesystem;
        $this->events = $events;
    }

    /**
     * Work out what publishing $output would change, without changing anything.
     *
     * @param bool $clean Also delete leftovers by the pre-Wave 6 extension rule.
     *
     * @return array{write: string[], unchanged: string[], delete: string[], manifest: array<string, string>, stat: array<string, int[]>}
     *         `stat` holds the [size, mtime] of unchanged files that were recognised without reading them.
     */
    public function plan(BuildOutput $output, bool $clean = false): array
    {
        $manifest = [];
        $write = [];
        $unchanged = [];
        $stat = [];

        $previous = $this->previousManifest();
        $recorded = ($previous['hash'] ?? null) === self::HASH ? $previous : ['files' => [], 'stat' => []];

        foreach ($output->files() as $path => $file) {
            $hash = $this->hashStaged($file);
            $manifest[$path] = $hash;

            if (($recorded['files'][$path] ?? null) === $hash && isset($recorded['stat'][$path])
                && $this->statInBuild($path) === $recorded['stat'][$path]) {
                $unchanged[] = $path;
                $stat[$path] = $recorded['stat'][$path];
            } elseif ($this->hashInBuild($path) === $hash) {
                $unchanged[] = $path;
            } else {
                $write[] = $path;
            }
        }

        $delete = [];

        foreach ($previous['files'] ?? [] as $path => $hash) {
            if (!isset($manifest[$path]) && $this->hashInBuild($path, $previous['hash']) === $hash) {
                $delete[] = $path;
            }
        }

        if ($clean) {
            foreach ($this->legacyLeftovers() as $path) {
                if (!isset($manifest[$path]) && !in_array($path, $delete, true)) {
                    $delete[] = $path;
                }
            }
        }

        return [
            'write' => $write,
            'unchanged' => $unchanged,
            'delete' => $delete,
            'manifest' => $manifest,
            'stat' => $stat,
        ];
    }

    /**
     * Apply the plan for $output to build/ and save the new manifest.
     *
     * @return array The plan that was applied, see plan().
     */
    public function publish(BuildOutput $output, bool $clean = false): array
    {
        // Before anything is checked or written: a stat is only trusted for an
        // mtime older than this second (see the class comment).
        $started = time();
        $plan = $this->plan($output, $clean);
        $files = $output->files();

        foreach ($plan['write'] as $path) {
            $this->writeStaged($this->buildPath($path), $files[$path]);
            $this->dispatch(new FileWritten($path));
        }

        foreach ($plan['unchanged'] as $path) {
            $this->dispatch(new FileUnchanged($path));
        }

        foreach ($plan['delete'] as $path) {
            $this->filesystem->delete($this->buildPath($path));
            $this->removeEmptyParents($path);
            $this->dispatch(new FileDeleted($path));
        }

        ksort($plan['manifest'], SORT_STRING);
        $this->filesystem->write(self::MANIFEST, json_encode(
            [
                'version' => self::MANIFEST_VERSION,
                'hash' => self::HASH,
                'files' => $plan['manifest'],
                'stat' => $this->statsToRecord($plan, $started),
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . "\n");

        return $plan;
    }

    private function dispatch(object $event)
    {
        if ($this->events !== null) {
            $this->events->dispatch($event);
        }
    }

    /**
     * @return array{hash: string, files: array<string, string>}|null Null when there is no usable manifest.
     */
    private function previousManifest()
    {
        if (!$this->filesystem->fileExists(self::MANIFEST)) {
            return null;
        }

        $manifest = json_decode($this->filesystem->read(self::MANIFEST), true);

        if (!is_array($manifest) || !isset($manifest['files']) || !is_array($manifest['files'])) {
            return null;
        }

        // Version 1 manifests have no `hash` and hold sha256.
        $algorithm = $manifest['hash'] ?? self::LEGACY_HASH;

        if (!is_string($algorithm) || !in_array($algorithm, [self::HASH, self::LEGACY_HASH], true)) {
            return null;
        }

        return [
            'hash' => $algorithm,
            'files' => array_filter($manifest['files'], function ($hash, $path) {
                return is_string($path) && is_string($hash);
            }, ARRAY_FILTER_USE_BOTH),
            'stat' => array_filter(is_array($manifest['stat'] ?? null) ? $manifest['stat'] : [], function ($stat, $path) {
                return is_string($path) && is_array($stat) && count($stat) === 2
                    && is_int($stat[0] ?? null) && is_int($stat[1] ?? null);
            }, ARRAY_FILTER_USE_BOTH),
        ];
    }

    /**
     * Size and mtime of every published file whose mtime is older than the
     * second publishing started in (see the class comment). Stats checked in
     * plan() are reused.
     *
     * @return array<string, int[]> path => [size, mtime]
     */
    private function statsToRecord(array $plan, int $started): array
    {
        $stats = [];

        foreach (array_keys($plan['manifest']) as $path) {
            $stat = $plan['stat'][$path] ?? $this->statInBuild($path);

            if ($stat !== null && $stat[1] < $started) {
                $stats[$path] = $stat;
            }
        }

        return $stats;
    }

    /**
     * @return int[]|null [size, mtime] of the file in build/, or null when there is none.
     */
    private function statInBuild(string $path)
    {
        $buildPath = $this->buildPath($path);

        try {
            return [$this->filesystem->fileSize($buildPath), $this->filesystem->lastModified($buildPath)];
        } catch (UnableToRetrieveMetadata $exception) {
            return null;
        }
    }

    /**
     * Files in build/ that the pre-Wave 6 engine deleted before every build.
     *
     * @return string[] Paths relative to build/.
     */
    private function legacyLeftovers(): array
    {
        if (!$this->filesystem->directoryExists(self::BUILD_DIRECTORY)) {
            return [];
        }

        $leftovers = [];

        foreach (Listing::contents($this->filesystem, self::BUILD_DIRECTORY, true) as $file) {
            if ($file['type'] === 'file' && !in_array($file['extension'], self::LEGACY_KEPT_EXTENSIONS, true)) {
                $leftovers[] = substr($file['path'], strlen(self::BUILD_DIRECTORY) + 1);
            }
        }

        return $leftovers;
    }

    /**
     * @param string|SourceFile $file
     */
    private function hashStaged($file): string
    {
        if ($file instanceof SourceFile) {
            return $this->hashStream($file->path(), self::HASH);
        }

        return hash(self::HASH, $file);
    }

    /**
     * @return string|null Null when build/ has no file at $path.
     */
    private function hashInBuild(string $path, string $algorithm = self::HASH)
    {
        $buildPath = $this->buildPath($path);

        if (!$this->filesystem->fileExists($buildPath)) {
            return null;
        }

        return $this->hashStream($buildPath, $algorithm);
    }

    private function hashStream(string $path, string $algorithm): string
    {
        $stream = $this->filesystem->readStream($path);

        try {
            $context = hash_init($algorithm);
            hash_update_stream($context, $stream);

            return hash_final($context);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * @param string|SourceFile $file
     */
    private function writeStaged(string $buildPath, $file)
    {
        if (!$file instanceof SourceFile) {
            $this->filesystem->write($buildPath, $file);

            return;
        }

        $stream = $this->filesystem->readStream($file->path());

        try {
            $this->filesystem->writeStream($buildPath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Remove directories a deletion left empty, up to (not including) build/.
     */
    private function removeEmptyParents(string $path)
    {
        $directory = dirname($path);

        while ($directory !== '.' && $directory !== '') {
            $buildDirectory = $this->buildPath($directory);

            if (iterator_to_array($this->filesystem->listContents($buildDirectory, false), false) !== []) {
                return;
            }

            $this->filesystem->deleteDirectory($buildDirectory);
            $directory = dirname($directory);
        }
    }

    private function buildPath(string $path): string
    {
        return self::BUILD_DIRECTORY . '/' . $path;
    }
}
