<?php

declare(strict_types=1);

// Child process for the concurrency test: wait for the shared start time, then try to publish one file.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Filesystem\ProjectWriter;

$arguments = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
$root = $arguments[1] ?? null;
$startAt = $arguments[2] ?? null;
if (!is_string($root) || !is_string($startAt)) {
    exit(2);
}
while (microtime(true) < (float) $startAt) {
    usleep(500);
}
try {
    (new ProjectWriter($root))->write((new CodeGenerator())->generate(GeneratorKind::JOB, 'Contended', 'Race'));
    echo 'created';
} catch (Throwable $failure) {
    echo get_class($failure);
}
