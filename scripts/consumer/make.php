<?php

declare(strict_types=1);

// Console entry point of the disposable consumer project built by scripts/consumer-check.php.
require __DIR__ . '/vendor/autoload.php';

$registry = GouveaTech\Generators\Console\MakeCommands::register(new GouveaTech\Console\CommandRegistry(), __DIR__, 'App', 'src');
$arguments = $_SERVER['argv'] ?? [];
exit((new GouveaTech\Console\Application($registry, 'consumer'))->run(is_array($arguments) ? $arguments : []));
