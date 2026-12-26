<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Audit;

use GouveaTech\Console\Application;
use GouveaTech\Console\BufferedOutput;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Console\MakeCommands;
use GouveaTech\Generators\Exception\GenerationException;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use GouveaTech\Generators\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Regressions for the defects found by the independent P2 audit GT-FRAMEWORK-074. Each one fails on the P1 source. */
#[Group('audit-074')]
final class AuditRegressionTest extends TestCase
{
    /** D1: the generated repository failed PHPStan at the maximum level (property.onlyWritten). */
    public function testEveryGeneratedTemplatePassesPhpstanAtTheMaximumLevel(): void
    {
        $root = TemporaryProject::create();
        try {
            $generator = new CodeGenerator('GeneratorFixture');
            $writer = new ProjectWriter($root);
            foreach (GeneratorKind::cases() as $kind) {
                $writer->write($kind === GeneratorKind::MIGRATION
                    ? $generator->generate($kind, 'CreateOrders', migrationVersion: '20260102030405')
                    : $generator->generate($kind, 'Orders', 'Billing'));
            }

            $repository = dirname(__DIR__, 2);
            $slashed = static fn (string $path): string => str_replace('\\', '/', $path);
            $configuration = $root . DIRECTORY_SEPARATOR . 'phpstan.neon';
            $neon = "parameters:\n    level: max\n    paths:\n"
                . "        - '" . $slashed($root) . "/src'\n"
                . "        - '" . $slashed($root) . "/tests'\n"
                . "        - '" . $slashed($root) . "/database'\n"
                . "    tmpDir: '" . $slashed($root) . "/.phpstan'\n"
                . "    bootstrapFiles:\n        - '" . $slashed($repository) . "/vendor/autoload.php'\n";
            self::assertNotFalse(file_put_contents($configuration, $neon));

            [$exitCode, $stdout, $stderr] = self::runProcess([
                PHP_BINARY,
                $repository . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'phpstan' . DIRECTORY_SEPARATOR . 'phpstan' . DIRECTORY_SEPARATOR . 'phpstan.phar',
                'analyse',
                '--configuration=' . $configuration,
                '--no-progress',
                '--error-format=json',
                '--memory-limit=1G',
            ], $root);

            $report = json_decode($stdout, true);
            self::assertIsArray($report, 'PHPStan did not produce a JSON report: ' . $stderr);
            self::assertIsArray($report['totals'] ?? null);
            self::assertSame(0, $report['totals']['file_errors'] ?? null, 'Generated code must be PHPStan max clean: ' . $stdout);
            self::assertSame(0, $report['totals']['errors'] ?? null, $stdout);
            self::assertSame(0, $exitCode, $stdout . $stderr);
        } finally {
            TemporaryProject::remove($root);
        }
    }

    /** D2: long names produced a policy name that AuthorizationManager rejects at runtime. */
    public function testPolicyNamesStayWithinTheAuthorizationRuleNameContract(): void
    {
        $generator = new CodeGenerator();
        $rejected = 0;
        foreach ([1, 8, 20, 28, 29, 30, 32] as $repetitions) {
            $name = str_repeat('Ab', $repetitions);
            try {
                $file = $generator->generate(GeneratorKind::POLICY, $name);
            } catch (GenerationException) {
                $rejected++;
                continue;
            }
            if (preg_match("/return '([^']*)';/", $file->contents, $match) !== 1) {
                self::fail('The policy name is missing.');
            }
            self::assertSame(1, preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/D', $match[1]), 'Invalid Authorization rule name: ' . $match[1]);
        }
        self::assertGreaterThan(0, $rejected, 'A name too long for the rule-name contract must be refused.');

        // The longest accepted subject (57 characters of snake case) still yields a valid 64-character rule name.
        $file = $generator->generate(GeneratorKind::POLICY, 'A' . str_repeat('b', 56));
        self::assertStringContainsString("return 'a" . str_repeat('b', 56) . "_policy';", $file->contents);
    }

    /** D3: --dry-run reported success for a file the real run refuses. */
    public function testDryRunFailsExactlyWhereTheWriteWouldBeRefused(): void
    {
        $root = TemporaryProject::create();
        try {
            $app = new Application(MakeCommands::register(new CommandRegistry(), $root), 'test');
            $tokens = ['make:command', 'Rebuild'];

            self::assertSame(0, $app->runArguments($tokens, new BufferedOutput()));
            $target = $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Console' . DIRECTORY_SEPARATOR . 'Command' . DIRECTORY_SEPARATOR . 'RebuildCommand.php';
            self::assertNotFalse(file_put_contents($target, 'owner content'));

            $output = new BufferedOutput();
            self::assertSame(1, $app->runArguments([...$tokens, '--dry-run'], $output), 'The preview of an existing target must fail.');
            self::assertStringContainsString('already exists', self::text($output));
            self::assertStringNotContainsString('Preview:', self::text($output));
            self::assertSame('owner content', file_get_contents($target));

            self::assertNotFalse(file_put_contents($root . DIRECTORY_SEPARATOR . 'tests', 'occupied'));
            self::assertSame(1, $app->runArguments(['make:test', 'Rebuild', '--dry-run'], new BufferedOutput()), 'An occupied path segment must fail the preview.');
            self::assertSame('occupied', file_get_contents($root . DIRECTORY_SEPARATOR . 'tests'));

            self::assertSame(0, $app->runArguments(['make:job', 'Rebuild', '--namespace', 'Fresh', '--dry-run'], new BufferedOutput()));
            self::assertDirectoryDoesNotExist($root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Fresh', 'A preview creates nothing.');
        } finally {
            TemporaryProject::remove($root);
        }
    }

    private static function text(BufferedOutput $output): string
    {
        return implode('', array_map(static fn (array $message): string => $message['text'], $output->messages()));
    }

    /**
     * @param list<string> $command
     * @return array{int, string, string}
     */
    private static function runProcess(array $command, string $directory): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
        if (!is_resource($process)) {
            throw new RuntimeException('PHPStan could not be started.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), is_string($stdout) ? $stdout : '', is_string($stderr) ? $stderr : ''];
    }
}
