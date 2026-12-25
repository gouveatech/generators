<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Code;

use InvalidArgumentException;

final class GeneratedFile
{
    public function __construct(
        public readonly string $relativePath,
        public readonly string $contents,
    ) {
        if ($relativePath === '' || str_contains($relativePath, "\0") || str_contains($relativePath, '\\')) {
            throw new InvalidArgumentException('Generated paths must be non-empty, portable relative paths.');
        }
        if (str_starts_with($relativePath, '/') || preg_match('/^[A-Za-z]:/', $relativePath) === 1) {
            throw new InvalidArgumentException('Generated paths must stay relative to the configured project root.');
        }

        $segments = explode('/', $relativePath);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('/[<>:"|?*\x00-\x1F]/', $segment) === 1 || preg_match('/[. ]$/', $segment) === 1) {
                throw new InvalidArgumentException('Generated paths contain an invalid segment.');
            }

            $deviceName = strtoupper((string) preg_replace('/\..*$/', '', $segment));
            if (in_array($deviceName, ['CON', 'PRN', 'AUX', 'NUL', 'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9', 'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9'], true)) {
                throw new InvalidArgumentException('Generated paths contain a reserved device name.');
            }
        }

        if (strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION)) !== 'php') {
            throw new InvalidArgumentException('Generated files must use the PHP extension.');
        }
        if (strlen($contents) > 1_048_576) {
            throw new InvalidArgumentException('Generated content exceeds the one MiB safety limit.');
        }
    }
}
