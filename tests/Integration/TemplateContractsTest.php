<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Integration;

use Composer\Autoload\ClassLoader;
use GouveaTech\Authorization\Contract\AuthorizationPolicyInterface;
use GouveaTech\Console\CommandInterface;
use GouveaTech\DataLayer\Connection;
use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use GouveaTech\Generators\Tests\Support\TemporaryProject;
use GouveaTech\Mvc\View\ComponentInterface;
use GouveaTech\Persistence\Migration\MigrationDiscoverer;
use GouveaTech\Persistence\Migration\MigrationInterface;
use GouveaTech\Queues\Contract\JobHandlerInterface;
use GouveaTech\Testing\PHPUnit\TestCase as FrameworkTestCase;
use GouveaTech\Validator\ValidationResult;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

final class TemplateContractsTest extends PHPUnitTestCase
{
    public function testGeneratedFilesLoadAgainstStablePublicFrameworkContracts(): void
    {
        $root = TemporaryProject::create();
        try {
            $loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
            self::assertInstanceOf(ClassLoader::class, $loader);
            $loader->addPsr4('GeneratorFixture\\', $root . DIRECTORY_SEPARATOR . 'src');
            $loader->addPsr4('GeneratorFixture\\Tests\\', $root . DIRECTORY_SEPARATOR . 'tests');

            $generator = new CodeGenerator('GeneratorFixture');
            $writer = new ProjectWriter($root);
            $files = [
                $generator->generate(GeneratorKind::CONTROLLER, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::REPOSITORY, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::VALIDATOR, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::POLICY, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::COMPONENT, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::JOB, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::COMMAND, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::TEST, 'Orders', 'Billing'),
                $generator->generate(GeneratorKind::MIGRATION, 'CreateOrders', migrationVersion: '20260102030405'),
            ];
            foreach ($files as $file) {
                $writer->write($file);
            }

            self::assertTrue(class_exists('GeneratorFixture\\Billing\\Controller\\OrdersController'));
            self::assertTrue(class_exists('GeneratorFixture\\Billing\\Repository\\OrdersRepository'));
            self::assertTrue(class_exists('GeneratorFixture\\Billing\\Validator\\OrdersValidator'));
            self::assertTrue(class_exists('GeneratorFixture\\Billing\\Authorization\\Policy\\OrdersPolicy'));
            self::assertTrue(class_exists('GeneratorFixture\\Billing\\Component\\OrdersComponent'));
            self::assertTrue(class_exists('GeneratorFixture\\Billing\\Queue\\Job\\OrdersHandler'));
            self::assertTrue(class_exists('GeneratorFixture\\Billing\\Console\\Command\\OrdersCommand'));
            self::assertTrue(class_exists('GeneratorFixture\\Tests\\Billing\\Unit\\OrdersTest'));

            self::assertTrue(is_subclass_of('GeneratorFixture\\Billing\\Authorization\\Policy\\OrdersPolicy', AuthorizationPolicyInterface::class));
            self::assertTrue(is_subclass_of('GeneratorFixture\\Billing\\Component\\OrdersComponent', ComponentInterface::class));
            self::assertTrue(is_subclass_of('GeneratorFixture\\Billing\\Queue\\Job\\OrdersHandler', JobHandlerInterface::class));
            self::assertTrue(is_subclass_of('GeneratorFixture\\Billing\\Console\\Command\\OrdersCommand', CommandInterface::class));
            self::assertTrue(is_subclass_of('GeneratorFixture\\Tests\\Billing\\Unit\\OrdersTest', PHPUnitTestCase::class));

            self::assertTrue(\GouveaTech\Validator\Schema::make([])->validate([])->passes());

            $migrations = (new MigrationDiscoverer())->discover($root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations');
            self::assertCount(1, $migrations);
            self::assertInstanceOf(MigrationInterface::class, $migrations[0]->migration);
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testAllTemplateContractPackagesAreInstalledFromComposer(): void
    {
        self::assertTrue(interface_exists(AuthorizationPolicyInterface::class));
        self::assertTrue(class_exists(Connection::class));
        self::assertTrue(interface_exists(ComponentInterface::class));
        self::assertTrue(class_exists(MigrationDiscoverer::class));
        self::assertTrue(interface_exists(JobHandlerInterface::class));
        self::assertTrue(class_exists(ValidationResult::class));
        self::assertTrue(class_exists(FrameworkTestCase::class));
    }
}
