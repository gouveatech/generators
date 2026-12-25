<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Code;

enum GeneratorKind: string
{
    case MIGRATION = 'migration';
    case CONTROLLER = 'controller';
    case REPOSITORY = 'repository';
    case VALIDATOR = 'validator';
    case POLICY = 'policy';
    case COMPONENT = 'component';
    case JOB = 'job';
    case COMMAND = 'command';
    case TEST = 'test';

    public function commandName(): string
    {
        return 'make:' . $this->value;
    }
}
