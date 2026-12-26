<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Console;

use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\InputInterface;
use GouveaTech\Console\OutputInterface;
use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use GouveaTech\Generators\Exception\GenerationException;

final class MakeCommand implements CommandInterface
{
    public function __construct(
        private readonly GeneratorKind $kind,
        private readonly CodeGenerator $generator,
        private readonly ProjectWriter $writer,
    ) {
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = $input->argument('name');
        if (!is_string($name)) {
            throw new GenerationException('A class name is required.');
        }

        $namespace = $input->option('namespace');
        if ($namespace !== null && !is_string($namespace)) {
            throw new GenerationException('The namespace suffix must be a string.');
        }
        $version = $input->option('migration-version');
        if ($version !== null && !is_string($version)) {
            throw new GenerationException('The migration version must be a string.');
        }
        $dryRun = $input->option('dry-run');
        if (!is_bool($dryRun)) {
            throw new GenerationException('The dry-run option must be boolean.');
        }

        $file = $this->generator->generate($this->kind, $name, $namespace, $version);
        if ($dryRun) {
            // A preview must fail exactly where the real write would be refused, without creating anything.
            $this->writer->assertWritable($file);
            $output->writeLine('Preview: ' . $file->relativePath);
            $output->write($file->contents);

            return 0;
        }

        $this->writer->write($file);
        $output->writeLine('Created ' . $file->relativePath);

        return 0;
    }
}
