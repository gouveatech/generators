<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Code;

use GouveaTech\Console\Application;
use GouveaTech\Console\BufferedOutput;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Console\MakeCommands;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use GouveaTech\Generators\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class DeterminismTest extends TestCase
{
    /**
     * SHA-256 of each template for fixed inputs. The same values are expected on every PHP version and on both
     * Windows and Linux, which proves the bytes do not depend on the platform, the clock or the project location.
     */
    private const GOLDEN = [
        'migration' => ['database/migrations/20261225120000_create_invoice_items.php', 'ec78f847c16d934754cafb518d471988ca12c086792ced1228cc4d727290eefd'],
        'controller' => ['app/Billing/Ledger/Controller/InvoiceItemController.php', 'cd99de12e98499e01ea29fb4d1fccfb02c33c38c377efc360d91bd756c439d6c'],
        'repository' => ['app/Billing/Ledger/Repository/InvoiceItemRepository.php', 'd72151e698915a2a0df00a45fa409c8365d2f4037a317476624e9f4a852a865d'],
        'validator' => ['app/Billing/Ledger/Validator/InvoiceItemValidator.php', '1ca280576494a77e98c329a35684f6709613dc5760c550b1e52c5bc563cd0fef'],
        'policy' => ['app/Billing/Ledger/Authorization/Policy/InvoiceItemPolicy.php', 'c3b58747de87f8bd87cf60e2b96f5e69a724dd437ba2d2c016f80b73944031be'],
        'component' => ['app/Billing/Ledger/Component/InvoiceItemComponent.php', '1c4f5cf9eeaf1d1e4b28f69bcacc80b347c7baacb43cf64a31bf4544cc604357'],
        'job' => ['app/Billing/Ledger/Queue/Job/InvoiceItemHandler.php', '04413806bcfccf746a1ab4cc57591b2350db2f1b5a5174d1d22ee9b45d84693a'],
        'command' => ['app/Billing/Ledger/Console/Command/InvoiceItemCommand.php', '483a3caff4f356d383b780ffa6d6cc6d6c7c0d165a56504c69c472f66fcf8467'],
        'test' => ['tests/Billing/Ledger/Unit/InvoiceItemTest.php', '2c6b22a933efeefdcc8b52563d7f111c1e1b5639333ac080b544a5e76ecc4ab3'],
    ];

    public function testEveryTemplateMatchesItsPlatformIndependentDigest(): void
    {
        $generator = new CodeGenerator('Acme', 'app');
        foreach (GeneratorKind::cases() as $kind) {
            [$path, $digest] = self::GOLDEN[$kind->value];
            $file = $kind === GeneratorKind::MIGRATION
                ? $generator->generate($kind, 'CreateInvoiceItems', null, '20261225120000')
                : $generator->generate($kind, 'InvoiceItem', 'Billing\\Ledger');

            self::assertSame($path, $file->relativePath, $kind->value);
            self::assertSame($digest, hash('sha256', $file->contents), $kind->value);
            self::assertStringNotContainsString("\r", $file->contents, $kind->value);
        }
    }

    public function testRepeatedWritesInDifferentProjectsAreByteIdentical(): void
    {
        $first = TemporaryProject::create();
        $second = TemporaryProject::create();
        try {
            foreach ([$first, $second] as $root) {
                $app = new Application(MakeCommands::register(new CommandRegistry(), $root, 'Acme', 'app'), 'test');
                self::assertSame(0, $app->runArguments(['make:repository', 'InvoiceItem', '--namespace', 'Billing\\Ledger'], new BufferedOutput()));
                self::assertSame(0, $app->runArguments(['make:migration', 'CreateInvoiceItems', '--migration-version', '20261225120000'], new BufferedOutput()));
            }
            foreach (['repository', 'migration'] as $kind) {
                $path = str_replace('/', DIRECTORY_SEPARATOR, self::GOLDEN[$kind][0]);
                $one = file_get_contents($first . DIRECTORY_SEPARATOR . $path);
                $two = file_get_contents($second . DIRECTORY_SEPARATOR . $path);
                self::assertIsString($one);
                self::assertSame($one, $two);
                self::assertSame(self::GOLDEN[$kind][1], hash('sha256', $one));
            }
        } finally {
            TemporaryProject::remove($first);
            TemporaryProject::remove($second);
        }
    }

    public function testArgumentOrderDoesNotChangeThePreview(): void
    {
        $root = TemporaryProject::create();
        try {
            $app = new Application(MakeCommands::register(new CommandRegistry(), $root, 'Acme', 'app'), 'test');
            $previews = [];
            foreach ([
                ['make:policy', 'InvoiceItem', '--namespace', 'Billing\\Ledger', '--dry-run'],
                ['make:policy', '--dry-run', '--namespace', 'Billing\\Ledger', 'InvoiceItem'],
                ['make:policy', '--namespace=Billing\\Ledger', 'InvoiceItem', '--dry-run'],
            ] as $tokens) {
                $output = new BufferedOutput();
                self::assertSame(0, $app->runArguments($tokens, $output), implode(' ', $tokens));
                $previews[] = implode('', array_map(static fn (array $message): string => $message['text'], $output->messages()));
            }
            self::assertCount(1, array_unique($previews));
            self::assertStringContainsString('Preview: ' . self::GOLDEN['policy'][0], $previews[0]);
            self::assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'app');
        } finally {
            TemporaryProject::remove($root);
        }
    }

    /** D6: strtolower() followed the C locale before PHP 8.2, so tr_TR.ISO-8859-9 turned "I" into a non-ASCII byte. */
    #[Group('audit-074-locale')]
    public function testLowercasingDoesNotDependOnTheLocale(): void
    {
        $previous = setlocale(LC_CTYPE, '0');
        try {
            $locale = setlocale(LC_CTYPE, ['tr_TR.ISO-8859-9', 'tr_TR.ISO8859-9', 'tr_TR.iso88599', 'tr_TR', 'Turkish_Turkey.1254', 'tr-TR']);
            $required = getenv('GT_GENERATORS_REQUIRE_LOCALE');
            if (is_string($required) && $required !== '') {
                self::assertIsString($locale, 'The Turkish single-byte locale must be installed for this job.');
            }

            $generator = new CodeGenerator();
            $migration = $generator->generate(GeneratorKind::MIGRATION, 'IndexInvoiceItems', migrationVersion: '20261225120000');
            $policy = $generator->generate(GeneratorKind::POLICY, 'Invoice');

            self::assertSame('database/migrations/20261225120000_index_invoice_items.php', $migration->relativePath);
            self::assertStringContainsString("return 'invoice_policy';", $policy->contents);
        } finally {
            setlocale(LC_CTYPE, is_string($previous) ? $previous : 'C');
        }
    }
}
