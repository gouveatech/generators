<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Filesystem;

use GouveaTech\Generators\Code\GeneratedFile;
use GouveaTech\Generators\Exception\GenerationException;
use Throwable;

final class ProjectWriter
{
    private readonly string $root;

    public function __construct(string $projectRoot)
    {
        if ($projectRoot === '' || is_link($projectRoot)) {
            throw new GenerationException('The project root must be an existing directory, not a symbolic link.');
        }
        $resolved = realpath($projectRoot);
        if ($resolved === false || !is_dir($resolved)) {
            throw new GenerationException('The project root must be an existing directory.');
        }
        $this->root = rtrim($resolved, DIRECTORY_SEPARATOR);
    }

    /**
     * Check, without creating or changing anything, that write() would not be refused by the current state of
     * the project: an existing target, a linked or occupied path segment, or a segment resolving outside the root.
     */
    public function assertWritable(GeneratedFile $file): void
    {
        $segments = explode('/', $file->relativePath);
        $filename = array_pop($segments);

        $current = $this->root;
        foreach ($segments as $segment) {
            $candidate = $current . DIRECTORY_SEPARATOR . $segment;
            $this->assertUsableDirectorySegment($candidate);
            if (!is_dir($candidate)) {
                return;
            }
            $current = $this->resolveWithinRoot($candidate);
        }

        if ($this->targetExists($current . DIRECTORY_SEPARATOR . $filename)) {
            throw new GenerationException('The target file already exists; no file was changed.');
        }
    }

    public function write(GeneratedFile $file): void
    {
        $segments = explode('/', $file->relativePath);
        $filename = array_pop($segments);

        /** @var list<string> $createdDirectories */
        $createdDirectories = [];
        $published = false;
        try {
            $directory = $this->directory($segments, $createdDirectories);
            $target = $directory . DIRECTORY_SEPARATOR . $filename;
            if ($this->targetExists($target)) {
                throw new GenerationException('The target file already exists; no file was changed.');
            }

            $this->publish($directory, $target, $file->contents);
            $published = true;
        } finally {
            if (!$published) {
                $this->removeCreatedDirectories($createdDirectories);
            }
        }
    }

    private function publish(string $directory, string $target, string $contents): void
    {
        $temporary = null;
        $stream = null;
        try {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $temporary = $directory . DIRECTORY_SEPARATOR . '.gtgen-' . bin2hex(random_bytes(16));
                } catch (Throwable $failure) {
                    throw new GenerationException('A safe temporary file name could not be created.', 0, $failure);
                }
                $stream = @fopen($temporary, 'x+b');
                if (is_resource($stream)) {
                    break;
                }
                $temporary = null;
            }
            if (!is_resource($stream)) {
                throw new GenerationException('A safe temporary file could not be created.');
            }

            $temporaryDirectory = realpath(dirname($temporary));
            if ($temporaryDirectory === false || !$this->isWithinRoot($temporaryDirectory) || is_link($temporary)) {
                throw new GenerationException('The temporary file resolved outside the project.');
            }

            $this->writeAll($stream, $contents);
            $stream = null;

            $this->resolveWithinRoot($directory);
            $temporaryHash = hash_file('sha256', $temporary);
            if (!is_string($temporaryHash) || !hash_equals(hash('sha256', $contents), $temporaryHash)) {
                throw new GenerationException('The temporary content did not match the generated file.');
            }

            if (@link($temporary, $target)) {
                return;
            }
            if ($this->targetExists($target)) {
                throw new GenerationException('The target file already exists; no file was changed.');
            }

            // The filesystem refused a hard link (FAT, exFAT, some network or virtual machine shares). Exclusive
            // creation keeps the no-replacement guarantee: it fails on any existing path, symbolic links included.
            $this->publishByExclusiveCreation($target, $contents);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (is_string($temporary) && (is_file($temporary) || is_link($temporary))) {
                @unlink($temporary);
            }
        }
    }

    private function publishByExclusiveCreation(string $target, string $contents): void
    {
        $stream = @fopen($target, 'xb');
        if (!is_resource($stream)) {
            if ($this->targetExists($target)) {
                throw new GenerationException('The target file already exists; no file was changed.');
            }
            throw new GenerationException('The filesystem refused both a hard link and an exclusive file creation.');
        }

        $complete = false;
        try {
            $this->writeAll($stream, $contents);
            $stream = null;
            $targetHash = hash_file('sha256', $target);
            if (!is_string($targetHash) || !hash_equals(hash('sha256', $contents), $targetHash)) {
                throw new GenerationException('The published content did not match the generated file.');
            }
            $complete = true;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (!$complete) {
                // This process created the file exclusively above, so the partial file is its own.
                @unlink($target);
            }
        }
    }

    /** @param resource $stream The stream is closed on success. */
    private function writeAll($stream, string $contents): void
    {
        $offset = 0;
        $length = strlen($contents);
        while ($offset < $length) {
            $written = fwrite($stream, substr($contents, $offset));
            if (!is_int($written) || $written < 1) {
                throw new GenerationException('The generated content could not be written completely.');
            }
            $offset += $written;
        }
        if (!fflush($stream)) {
            throw new GenerationException('The generated content could not be flushed completely.');
        }
        if (function_exists('fsync') && !fsync($stream)) {
            throw new GenerationException('The generated content could not be synchronized to the filesystem.');
        }
        if (!fclose($stream)) {
            throw new GenerationException('The generated content could not be closed safely.');
        }
    }

    /**
     * @param list<string> $segments
     * @param list<string> $createdDirectories Receives each directory this call created, outermost first.
     * @param-out list<string> $createdDirectories
     */
    private function directory(array $segments, array &$createdDirectories): string
    {
        $current = $this->root;
        foreach ($segments as $segment) {
            $candidate = $current . DIRECTORY_SEPARATOR . $segment;
            $this->assertUsableDirectorySegment($candidate);
            if (!is_dir($candidate)) {
                if (@mkdir($candidate)) {
                    $createdDirectories[] = $candidate;
                } elseif (!is_dir($candidate)) {
                    throw new GenerationException('A generated directory could not be created.');
                }
            }
            $current = $this->resolveWithinRoot($candidate);
        }

        return $current;
    }

    private function assertUsableDirectorySegment(string $candidate): void
    {
        if (is_link($candidate)) {
            throw new GenerationException('Symbolic links and junctions are not allowed in generated paths.');
        }
        if (file_exists($candidate) && !is_dir($candidate)) {
            throw new GenerationException('A generated directory path is occupied by a non-directory.');
        }
    }

    private function resolveWithinRoot(string $directory): string
    {
        $resolved = realpath($directory);
        if ($resolved === false || !$this->isWithinRoot($resolved) || !is_dir($resolved)) {
            throw new GenerationException('A generated directory resolved outside the project.');
        }

        return $resolved;
    }

    /** @param list<string> $createdDirectories */
    private function removeCreatedDirectories(array $createdDirectories): void
    {
        foreach (array_reverse($createdDirectories) as $directory) {
            // rmdir() only removes an empty directory, so anything another process put there is kept.
            if (is_dir($directory) && !is_link($directory)) {
                @rmdir($directory);
            }
        }
    }

    private function isWithinRoot(string $path): bool
    {
        $rootPrefix = $this->root . DIRECTORY_SEPARATOR;
        if (DIRECTORY_SEPARATOR === '\\') {
            return str_starts_with(strtolower($path . DIRECTORY_SEPARATOR), strtolower($rootPrefix));
        }

        return str_starts_with($path . DIRECTORY_SEPARATOR, $rootPrefix);
    }

    private function targetExists(string $path): bool
    {
        return is_link($path) || file_exists($path);
    }
}
