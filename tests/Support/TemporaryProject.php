<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class TemporaryProject
{
    public static function create(): string
    {
        $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'gt-generators-' . bin2hex(random_bytes(12));
        if (!mkdir($path)) {
            throw new RuntimeException('A temporary project directory could not be created.');
        }

        return $path;
    }

    public static function remove(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            if (!$entry instanceof SplFileInfo) {
                throw new RuntimeException('An unexpected entry was found in the temporary project.');
            }
            $entryPath = $entry->getPathname();
            if ($entry->isLink() || $entry->isFile()) {
                if (!unlink($entryPath)) {
                    throw new RuntimeException('A temporary project file could not be removed.');
                }
            } elseif ($entry->isDir() && !rmdir($entryPath)) {
                throw new RuntimeException('A temporary project directory could not be removed.');
            }
        }
        if (!rmdir($path)) {
            throw new RuntimeException('A temporary project root could not be removed.');
        }
    }
}
