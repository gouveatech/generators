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

    public function write(GeneratedFile $file): void
    {
        $segments = explode('/', $file->relativePath);
        $filename = array_pop($segments);

        $directory = $this->directory($segments);
        $target = $directory . DIRECTORY_SEPARATOR . $filename;
        if ($this->targetExists($target)) {
            throw new GenerationException('The target file already exists; no file was changed.');
        }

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

            $offset = 0;
            $length = strlen($file->contents);
            while ($offset < $length) {
                $written = fwrite($stream, substr($file->contents, $offset));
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
                $stream = null;
                throw new GenerationException('The generated content could not be closed safely.');
            }
            $stream = null;

            $resolvedDirectory = realpath($directory);
            if ($resolvedDirectory === false || !$this->isWithinRoot($resolvedDirectory)) {
                throw new GenerationException('The target directory resolved outside the project.');
            }
            $temporaryHash = hash_file('sha256', $temporary);
            if (!is_string($temporaryHash) || !hash_equals(hash('sha256', $file->contents), $temporaryHash)) {
                throw new GenerationException('The temporary content did not match the generated file.');
            }

            if (!@link($temporary, $target)) {
                throw new GenerationException('The file could not be published without replacing an existing path.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (is_string($temporary) && (is_file($temporary) || is_link($temporary))) {
                @unlink($temporary);
            }
        }
    }

    /** @param list<string> $segments */
    private function directory(array $segments): string
    {
        $current = $this->root;
        foreach ($segments as $segment) {
            $candidate = $current . DIRECTORY_SEPARATOR . $segment;
            if (is_link($candidate)) {
                throw new GenerationException('Symbolic links and junctions are not allowed in generated paths.');
            }
            if (file_exists($candidate) && !is_dir($candidate)) {
                throw new GenerationException('A generated directory path is occupied by a non-directory.');
            }
            if (!is_dir($candidate) && !@mkdir($candidate)) {
                if (!is_dir($candidate)) {
                    throw new GenerationException('A generated directory could not be created.');
                }
            }
            $resolved = realpath($candidate);
            if ($resolved === false || !$this->isWithinRoot($resolved) || !is_dir($resolved)) {
                throw new GenerationException('A generated directory resolved outside the project.');
            }
            $current = $resolved;
        }

        return $current;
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
