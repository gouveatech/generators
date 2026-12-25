<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Code;

use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Exception\GenerationException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

final class CodeGeneratorTest extends TestCase
{
    /** @return iterable<string, array{GeneratorKind, string, ?string, ?string, string, ?string}> */
    public static function templates(): iterable
    {
        yield 'migration' => [GeneratorKind::MIGRATION, 'CreateUsers', null, '20260102030405', 'database/migrations/20260102030405_create_users.php', null];
        yield 'controller' => [GeneratorKind::CONTROLLER, 'Orders', 'Billing', null, 'src/Billing/Controller/OrdersController.php', 'namespace App\\Billing\\Controller;'];
        yield 'repository' => [GeneratorKind::REPOSITORY, 'Orders', null, null, 'src/Repository/OrdersRepository.php', 'namespace App\\Repository;'];
        yield 'validator' => [GeneratorKind::VALIDATOR, 'Orders', null, null, 'src/Validator/OrdersValidator.php', 'namespace App\\Validator;'];
        yield 'policy' => [GeneratorKind::POLICY, 'Orders', null, null, 'src/Authorization/Policy/OrdersPolicy.php', 'namespace App\\Authorization\\Policy;'];
        yield 'component' => [GeneratorKind::COMPONENT, 'SummaryCard', null, null, 'src/Component/SummaryCardComponent.php', 'namespace App\\Component;'];
        yield 'job' => [GeneratorKind::JOB, 'SendInvoice', null, null, 'src/Queue/Job/SendInvoiceHandler.php', 'namespace App\\Queue\\Job;'];
        yield 'command' => [GeneratorKind::COMMAND, 'RebuildSearch', null, null, 'src/Console/Command/RebuildSearchCommand.php', 'namespace App\\Console\\Command;'];
        yield 'test' => [GeneratorKind::TEST, 'OrdersService', 'Billing', null, 'tests/Billing/Unit/OrdersServiceTest.php', 'namespace App\\Tests\\Billing\\Unit;'];
    }

    #[DataProvider('templates')]
    public function testEveryTemplateIsDeterministicAndUsesStrictTypes(
        GeneratorKind $kind,
        string $name,
        ?string $namespace,
        ?string $version,
        string $path,
        ?string $expectedNamespace,
    ): void {
        $generator = new CodeGenerator();
        $first = $generator->generate($kind, $name, $namespace, $version);
        $second = $generator->generate($kind, $name, $namespace, $version);

        self::assertSame($path, $first->relativePath);
        self::assertSame($first->relativePath, $second->relativePath);
        self::assertSame($first->contents, $second->contents);
        self::assertStringContainsString('declare(strict_types=1);', $first->contents);
        if ($expectedNamespace !== null) {
            self::assertStringContainsString($expectedNamespace, $first->contents);
        }
        if ($kind === GeneratorKind::TEST) {
            self::assertStringContainsString('class_exists(\\App\\Billing\\OrdersService::class)', $first->contents);
        }
        self::assertNotEmpty(token_get_all($first->contents, TOKEN_PARSE));
    }

    public function testMigrationVersionAndPersistenceFilenameAreExplicitAndValid(): void
    {
        $file = (new CodeGenerator())->generate(GeneratorKind::MIGRATION, 'CreateHTTPServer', migrationVersion: '20260203040506');

        self::assertSame('database/migrations/20260203040506_create_http_server.php', $file->relativePath);
        self::assertStringContainsString('return new class implements MigrationInterface', $file->contents);
        self::assertStringContainsString('Implement this migration before running it.', $file->contents);
    }

    public function testInvalidClassNamesAndNamespaceSuffixesAreRejected(): void
    {
        $generator = new CodeGenerator();
        foreach (['../Outside', 'orders', 'A\\B', 'Bad-Name', 'Class', 'A Name', str_repeat('A', 65)] as $name) {
            $this->assertThrows(static fn () => $generator->generate(GeneratorKind::COMPONENT, $name), GenerationException::class, 'Invalid class name was accepted: ' . $name);
        }

        foreach (['..\\Outside', '\\Root', 'Billing/Orders', 'CON'] as $namespace) {
            $this->assertThrows(static fn () => $generator->generate(GeneratorKind::COMPONENT, 'Card', $namespace), GenerationException::class, 'Invalid namespace suffix was accepted: ' . $namespace);
        }
    }

    public function testInvalidMigrationVersionsAreRejected(): void
    {
        $generator = new CodeGenerator();
        foreach ([null, '../20260102030405', '20260230040506', '2026010203040', '202601020304059'] as $version) {
            $this->assertThrows(static fn () => $generator->generate(GeneratorKind::MIGRATION, 'CreateUsers', migrationVersion: $version), GenerationException::class, 'Invalid migration version was accepted.');
        }
    }

    public function testSourceDirectoryTraversalAndReservedPathSegmentsAreRejected(): void
    {
        foreach (['../outside', 'C:/outside', 'src\\app', 'CON'] as $directory) {
            $this->assertThrows(static fn () => new CodeGenerator('App', $directory), GenerationException::class, 'Invalid source directory was accepted: ' . $directory);
        }
    }

    /** @param callable(): mixed $operation
     *  @param class-string<Throwable> $expected
     */
    private function assertThrows(callable $operation, string $expected, string $message): void
    {
        try {
            $operation();
        } catch (Throwable $failure) {
            Assert::assertInstanceOf($expected, $failure);

            return;
        }

        self::fail($message);
    }
}
