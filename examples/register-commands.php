<?php

declare(strict_types=1);

use GouveaTech\Console\Application;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Generators\Console\MakeCommands;

require dirname(__DIR__) . '/vendor/autoload.php';

$projectRoot = getcwd();
if ($projectRoot === false) {
    fwrite(STDERR, "Unable to resolve the current project directory.\n");
    exit(1);
}

$registry = MakeCommands::register(new CommandRegistry(), $projectRoot, 'App', 'src');
$arguments = $_SERVER['argv'] ?? [];
exit((new Application($registry, '0.1.0'))->run(is_array($arguments) ? $arguments : []));
