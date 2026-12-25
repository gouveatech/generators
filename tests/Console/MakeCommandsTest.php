<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Console;

use GouveaTech\Console\Application;
use GouveaTech\Console\BufferedOutput;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Generators\Console\MakeCommands;
use GouveaTech\Generators\Tests\Support\TemporaryProject;
use PHPUnit\Framework\TestCase;

final class MakeCommandsTest extends TestCase
{
    public function testRegistersAllNineRoadmapCommands(): void
    {
        $root = TemporaryProject::create();
        try {
            $registry = MakeCommands::register(new CommandRegistry(), $root);
            $names = array_map(static fn ($definition): string => $definition->name, $registry->definitions());
            sort($names, SORT_STRING);

            self::assertSame([
                'make:command',
                'make:component',
                'make:controller',
                'make:job',
                'make:migration',
                'make:policy',
                'make:repository',
                'make:test',
                'make:validator',
            ], $names);
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testDryRunShowsDeterministicFileWithoutCreatingIt(): void
    {
        $root = TemporaryProject::create();
        try {
            $app = new Application(MakeCommands::register(new CommandRegistry(), $root), 'test');
            $output = new BufferedOutput();

            self::assertSame(0, $app->runArguments(['make:component', 'Card', '--namespace', 'Billing', '--dry-run'], $output));
            $messages = $output->messages();
            $text = implode('', array_map(static fn (array $message): string => $message['text'], $messages));

            self::assertStringContainsString('Preview: src/Billing/Component/CardComponent.php', $text);
            self::assertStringContainsString('declare(strict_types=1);', $text);
            self::assertFileDoesNotExist($root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Billing' . DIRECTORY_SEPARATOR . 'Component' . DIRECTORY_SEPARATOR . 'CardComponent.php');
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testAllNineCommandsAcceptValidPreviewInput(): void
    {
        $root = TemporaryProject::create();
        try {
            $app = new Application(MakeCommands::register(new CommandRegistry(), $root), 'test');
            $scenarios = [
                ['make:migration', 'CreateUsers', '--migration-version', '20260102030405', '--dry-run'],
                ['make:controller', 'Users', '--dry-run'],
                ['make:repository', 'Users', '--dry-run'],
                ['make:validator', 'Users', '--dry-run'],
                ['make:policy', 'Users', '--dry-run'],
                ['make:component', 'Users', '--dry-run'],
                ['make:job', 'Users', '--dry-run'],
                ['make:command', 'Users', '--dry-run'],
                ['make:test', 'Users', '--dry-run'],
            ];

            foreach ($scenarios as $tokens) {
                self::assertSame(0, $app->runArguments($tokens, new BufferedOutput()));
            }
            self::assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'src');
            self::assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'tests');
            self::assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'database');
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testCommandWritesUnderRootAndRefusesSecondWrite(): void
    {
        $root = TemporaryProject::create();
        try {
            $app = new Application(MakeCommands::register(new CommandRegistry(), $root, 'App', 'app'), 'test');
            $output = new BufferedOutput();
            $tokens = ['make:validator', 'Account', '--namespace', 'Billing'];

            self::assertSame(0, $app->runArguments($tokens, $output));
            $target = $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Billing' . DIRECTORY_SEPARATOR . 'Validator' . DIRECTORY_SEPARATOR . 'AccountValidator.php';
            $original = file_get_contents($target);
            self::assertIsString($original);
            self::assertStringContainsString('namespace App\\Billing\\Validator;', $original);
            self::assertSame(1, $app->runArguments($tokens, new BufferedOutput()));
            self::assertSame($original, file_get_contents($target));
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testHostileNamespaceAndInvalidMigrationVersionFailWithoutWriting(): void
    {
        $root = TemporaryProject::create();
        try {
            $app = new Application(MakeCommands::register(new CommandRegistry(), $root), 'test');

            self::assertSame(1, $app->runArguments(['make:controller', 'Orders', '--namespace', '..\\Outside'], new BufferedOutput()));
            self::assertSame(1, $app->runArguments(['make:migration', 'CreateOrders', '--migration-version', '20260230040506'], new BufferedOutput()));
            self::assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'src');
            self::assertFileDoesNotExist($root . DIRECTORY_SEPARATOR . 'database');
        } finally {
            TemporaryProject::remove($root);
        }
    }
}
