<?php

declare(strict_types=1);

$loader = require dirname(__DIR__) . '/vendor/autoload.php';

// GT_GENERATORS_SOURCE runs the suite against another copy of src/, such as the P1 source extracted with
// `git archive`, to show that an audit regression fails before its correction.
$override = getenv('GT_GENERATORS_SOURCE');
if (is_string($override) && $override !== '') {
    $source = realpath($override);
    if ($source === false || !is_dir($source)) {
        fwrite(STDERR, "GT_GENERATORS_SOURCE must name an existing directory.\n");
        exit(1);
    }
    spl_autoload_register(static function (string $class) use ($source): void {
        $prefix = 'GouveaTech\\Generators\\';
        if (!str_starts_with($class, $prefix) || str_starts_with($class, $prefix . 'Tests\\')) {
            return;
        }
        $file = $source . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }, true, true);
}

return $loader;
