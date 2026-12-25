<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Console;

use GouveaTech\Console\ArgumentDefinition;
use GouveaTech\Console\CommandDefinition;
use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\OptionDefinition;
use GouveaTech\Console\ValueType;
use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Filesystem\ProjectWriter;

final class MakeCommands
{
    /** Register the nine P1 make:* commands in the official Console registry. */
    public static function register(
        CommandRegistry $registry,
        string $projectRoot,
        string $baseNamespace = 'App',
        string $sourceDirectory = 'src',
    ): CommandRegistry {
        $generator = new CodeGenerator($baseNamespace, $sourceDirectory);
        $writer = new ProjectWriter($projectRoot);

        foreach (GeneratorKind::cases() as $kind) {
            $options = $kind === GeneratorKind::MIGRATION
                ? [
                    new OptionDefinition('migration-version', ValueType::STRING, required: true, description: 'Required UTC migration version in YYYYMMDDHHMMSS form.'),
                    new OptionDefinition('dry-run', ValueType::BOOLEAN, default: false, description: 'Preview the exact file without writing.'),
                ]
                : [
                    new OptionDefinition('namespace', ValueType::STRING, description: 'Optional namespace suffix under the configured base namespace.'),
                    new OptionDefinition('dry-run', ValueType::BOOLEAN, default: false, description: 'Preview the exact file without writing.'),
                ];

            $registry->register(
                new CommandDefinition(
                    $kind->commandName(),
                    'Generate a deterministic ' . $kind->value . ' scaffold.',
                    [new ArgumentDefinition('name', description: 'PascalCase PHP class name without a type suffix.')],
                    $options,
                ),
                static fn (): CommandInterface => new MakeCommand($kind, $generator, $writer),
            );
        }

        return $registry;
    }
}
