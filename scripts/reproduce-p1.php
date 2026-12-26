<?php

declare(strict_types=1);

/*
 * Audit evidence for GT-FRAMEWORK-074: run the audit regression groups against another copy of src/ (the P1
 * source, extracted with `git archive d7b6222 src`) and require every selected test to fail there.
 *
 * Usage: php scripts/reproduce-p1.php <p1-src-directory> <phpunit-configuration> <group> [<group> ...]
 */

[, $source, $configuration] = $argv + [null, null, null];
$groups = array_slice($argv, 3);
if (!is_string($source) || !is_string($configuration) || $groups === []) {
    fwrite(STDERR, "Usage: php scripts/reproduce-p1.php <p1-src-directory> <phpunit-configuration> <group> [<group> ...]\n");
    exit(2);
}
if (realpath($source) === false || !is_file($configuration)) {
    fwrite(STDERR, "The P1 source directory and the PHPUnit configuration must exist.\n");
    exit(2);
}

$root = dirname(__DIR__);
$log = tempnam(sys_get_temp_dir(), 'gt-generators-p1-');
if ($log === false) {
    fwrite(STDERR, "A temporary JUnit log could not be created.\n");
    exit(2);
}

$command = [PHP_BINARY, $root . '/vendor/phpunit/phpunit/phpunit', '--configuration', $configuration, '--group', implode(',', $groups), '--log-junit', $log, '--do-not-cache-result'];
$environment = getenv();
$environment['GT_GENERATORS_SOURCE'] = (string) realpath($source);
$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
if (!is_resource($process)) {
    fwrite(STDERR, "PHPUnit could not be started.\n");
    exit(2);
}
stream_get_contents($pipes[1]);
stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);

$document = new DOMDocument();
$loaded = @$document->load($log);
@unlink($log);
if (!$loaded) {
    fwrite(STDERR, "PHPUnit did not write a JUnit log.\n");
    exit(1);
}

$total = 0;
$failed = 0;
foreach ($document->getElementsByTagName('testcase') as $case) {
    $total++;
    $outcome = 'PASSED';
    foreach (['failure', 'error'] as $kind) {
        if ($case->getElementsByTagName($kind)->length > 0) {
            $outcome = 'FAILS ON P1';
        }
    }
    if ($outcome !== 'PASSED') {
        $failed++;
    }
    printf("%-12s %s::%s\n", $outcome, $case->getAttribute('class'), $case->getAttribute('name'));
}

printf("%d of %d regression tests fail on the P1 source (PHPUnit exit %d).\n", $failed, $total, $exitCode);
exit($total > 0 && $failed === $total && $exitCode !== 0 ? 0 : 1);
