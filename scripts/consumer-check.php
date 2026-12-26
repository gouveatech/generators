<?php

declare(strict_types=1);

/*
 * Disposable Composer consumers for the generators (GT-FRAMEWORK-074):
 * - minimal: only the runtime requirement; the nine commands write and refuse a second write; output is linted;
 * - full: the public contract packages, an authoritative classmap after generation, PHPStan max on the generated
 *   files, the initial behaviour of each template and the generated PHPUnit test against a generated class.
 *
 * Usage: php scripts/consumer-check.php <new-work-directory>
 */

$work = $argv[1] ?? null;
if (!is_string($work) || $work === '' || file_exists($work)) {
    fwrite(STDERR, "Usage: php scripts/consumer-check.php <new-work-directory>\n");
    exit(2);
}
$repository = dirname(__DIR__);

function step(string $label): void
{
    fwrite(STDOUT, "== {$label}\n");
}

function fail(string $message): never
{
    fwrite(STDERR, "FAILED: {$message}\n");
    exit(1);
}

/** @return array{int, string} */
function run(string $command, string $directory): array
{
    $process = proc_open($command . ' 2>&1', [1 => ['pipe', 'w']], $pipes, $directory);
    if (!is_resource($process)) {
        fail('Could not start: ' . $command);
    }
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    return [proc_close($process), $output];
}

function mustRun(string $command, string $directory): string
{
    [$code, $output] = run($command, $directory);
    if ($code !== 0) {
        fail("{$command} exited {$code}:\n{$output}");
    }

    return $output;
}

/** @param array<string, mixed> $require
 *  @param array<string, mixed> $requireDev */
function project(string $directory, string $repository, array $require, array $requireDev): void
{
    if (!mkdir($directory, 0777, true)) {
        fail('Could not create ' . $directory);
    }
    $manifest = [
        'name' => 'fixture/generators-consumer',
        'type' => 'project',
        'repositories' => [['type' => 'path', 'url' => str_replace('\\', '/', $repository), 'options' => ['symlink' => false]]],
        'require' => ['php' => '>=8.1', 'gouveatech/generators' => '*@dev'] + $require,
        'autoload' => ['psr-4' => ['App\\' => 'src/']],
        'autoload-dev' => ['psr-4' => ['App\\Tests\\' => 'tests/']],
        'config' => ['allow-plugins' => (object) []],
        'minimum-stability' => 'stable',
    ];
    if ($requireDev !== []) {
        $manifest['require-dev'] = $requireDev;
    }
    file_put_contents($directory . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    if (!copy(__DIR__ . '/consumer/make.php', $directory . '/make.php')) {
        fail('Could not copy make.php');
    }
    mustRun('composer install --no-interaction --no-progress --prefer-dist', $directory);
}

/** @return list<string> */
function generateAll(string $directory, string $testSubject): array
{
    $php = escapeshellarg(PHP_BINARY);
    $commands = [
        'make:migration CreateOrders --migration-version 20260102030405',
        'make:controller Orders --namespace Billing',
        'make:repository Orders --namespace Billing',
        'make:validator Orders --namespace Billing',
        'make:policy Orders --namespace Billing',
        'make:component Orders --namespace Billing',
        'make:job Orders --namespace Billing',
        'make:command Orders --namespace Billing',
        $testSubject,
    ];
    $created = [];
    foreach ($commands as $command) {
        $output = mustRun("{$php} make.php {$command}", $directory);
        if (preg_match('/^Created (\S+\.php)\r?$/m', $output, $match) !== 1) {
            fail("{$command} did not report a created file:\n{$output}");
        }
        $created[] = $match[1];
        [$code] = run("{$php} make.php {$command}", $directory);
        if ($code !== 1) {
            fail("A second {$command} must be refused with exit 1, got {$code}.");
        }
    }

    return $created;
}

step('minimal consumer: runtime requirement only');
$minimal = $work . '/minimal';
project($minimal, $repository, [], []);
$installed = json_decode((string) file_get_contents($minimal . '/vendor/composer/installed.json'), true);
$names = array_map(static fn (array $package): string => (string) $package['name'], is_array($installed) ? $installed['packages'] : []);
sort($names);
if ($names !== ['gouveatech/console', 'gouveatech/generators']) {
    fail('The runtime must install only Console and the generators, got: ' . implode(', ', $names));
}
$files = generateAll($minimal, 'make:test Orders --namespace Billing');
foreach ($files as $file) {
    mustRun(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file), $minimal);
}
fwrite(STDOUT, 'Installed ' . implode(', ', $names) . '; ' . count($files) . " files generated and linted.\n");

step('full consumer: public contracts, authoritative classmap, PHPStan max, behaviour');
$full = $work . '/full';
project($full, $repository, [
    'gouveatech/authorization' => '^0.1.0',
    'gouveatech/datalayer' => '^0.2.0',
    'gouveatech/mvc' => '^0.1.0',
    'gouveatech/persistence' => '^0.2.0',
    'gouveatech/queues' => '^0.1.0',
    'gouveatech/validator' => '^0.1.0',
    'nyholm/psr7' => '^1.8',
], ['phpstan/phpstan' => '^2.1', 'phpunit/phpunit' => '^10.5']);
$files = generateAll($full, 'make:test OrdersController --namespace ' . escapeshellarg('Billing\\Controller'));
if (!copy(__DIR__ . '/consumer/behavior.php', $full . '/behavior.php')) {
    fail('Could not copy behavior.php');
}

mustRun('composer dump-autoload --classmap-authoritative --no-interaction', $full);
if (!str_contains((string) file_get_contents($full . '/vendor/composer/autoload_real.php'), 'setClassMapAuthoritative(true)')) {
    fail('The classmap is not authoritative.');
}
fwrite(STDOUT, mustRun(escapeshellarg(PHP_BINARY) . ' behavior.php', $full));

file_put_contents($full . '/phpstan.neon', "parameters:\n    level: max\n    paths: [src, tests, database]\n    tmpDir: .phpstan\n");
fwrite(STDOUT, mustRun(escapeshellarg(PHP_BINARY) . ' vendor/phpstan/phpstan/phpstan.phar analyse --no-progress --memory-limit=1G', $full));
fwrite(STDOUT, mustRun(escapeshellarg(PHP_BINARY) . ' vendor/phpunit/phpunit/phpunit tests', $full));

mustRun('composer dump-autoload --no-interaction', $full);
fwrite(STDOUT, mustRun(escapeshellarg(PHP_BINARY) . ' behavior.php', $full));

fwrite(STDOUT, "Consumer check passed on PHP " . PHP_VERSION . ' (' . PHP_OS_FAMILY . ").\n");
