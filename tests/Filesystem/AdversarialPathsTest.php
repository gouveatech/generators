<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Filesystem;

use GouveaTech\Console\Application;
use GouveaTech\Console\BufferedOutput;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratedFile;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Console\MakeCommands;
use GouveaTech\Generators\Exception\GenerationException;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use GouveaTech\Generators\Tests\Support\TemporaryProject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AdversarialPathsTest extends TestCase
{
    public function testAHardLinkedTargetIsNeverWrittenThrough(): void
    {
        $root = TemporaryProject::create();
        $outside = TemporaryProject::create();
        try {
            $victim = $outside . DIRECTORY_SEPARATOR . 'victim.php';
            self::assertNotFalse(file_put_contents($victim, 'outside content'));
            $directory = $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Console' . DIRECTORY_SEPARATOR . 'Command';
            self::assertTrue(mkdir($directory, 0777, true));
            self::assertTrue(link($victim, $directory . DIRECTORY_SEPARATOR . 'LinkedCommand.php'));

            $file = (new CodeGenerator())->generate(GeneratorKind::COMMAND, 'Linked');
            $writer = new ProjectWriter($root);
            $this->assertRefused(static fn () => $writer->assertWritable($file));
            $this->assertRefused(static fn () => $writer->write($file));
            self::assertSame('outside content', file_get_contents($victim));
            self::assertSame([], self::temporaryFiles($directory));
        } finally {
            TemporaryProject::remove($root);
            TemporaryProject::remove($outside);
        }
    }

    public function testALinkedDirectorySegmentCannotRedirectTheWrite(): void
    {
        $root = TemporaryProject::create();
        $outside = TemporaryProject::create();
        $link = $root . DIRECTORY_SEPARATOR . 'src';
        try {
            self::createDirectoryLink($outside, $link);
            $file = (new CodeGenerator())->generate(GeneratorKind::CONTROLLER, 'Escape');
            $writer = new ProjectWriter($root);

            $this->assertRefused(static fn () => $writer->assertWritable($file));
            $this->assertRefused(static fn () => $writer->write($file));
            self::assertSame([], array_values(array_diff((array) scandir($outside), ['.', '..'])), 'Nothing reaches the link target.');
        } finally {
            self::removeDirectoryLink($link);
            TemporaryProject::remove($root);
            TemporaryProject::remove($outside);
        }
    }

    public function testHostileNamesNamespacesAndDirectoriesAreRefusedWithoutWriting(): void
    {
        $root = TemporaryProject::create();
        try {
            $app = new Application(MakeCommands::register(new CommandRegistry(), $root), 'test');
            $names = ["\u{FF2F}rders", "Orders\u{200B}", "Ord\u{0000}ers", 'Orders ', "Orders\n", "Orde\u{202E}rs", 'orders', '1Orders', 'Or-ders', 'Orders.php'];
            foreach ($names as $name) {
                self::assertSame(1, $app->runArguments(['make:controller', $name], new BufferedOutput()), 'Name accepted: ' . bin2hex($name));
            }
            $namespaces = ["Billing\\\u{FF2C}edger", "Bil\tling", 'Con', 'Billing\\NUL', 'Billing\\com1', 'Billing\\Lpt9', '\\Billing', 'Billing\\', 'Billing\\\\Ledger', 'Billing/Ledger', '..', 'Billing\\..\\Outside', 'C:\\Windows', 'Billing\\Ledger.'];
            foreach ($namespaces as $namespace) {
                self::assertSame(1, $app->runArguments(['make:controller', 'Orders', '--namespace', $namespace], new BufferedOutput()), 'Namespace accepted: ' . bin2hex($namespace));
            }
            self::assertSame(['.', '..'], scandir($root));

            foreach (['../outside', 'src/../..', '/absolute', 'C:/absolute', 'src\\windows', 'src/./x', 'aux', 'src/con.d', 'src/trailing.', ''] as $directory) {
                $this->assertRefused(static fn () => MakeCommands::register(new CommandRegistry(), $root, 'App', $directory));
            }
            foreach (['', '\\App', 'App\\', 'App\\\\Http', 'App\\9Http', 'App-Http', 'App\\Nul'] as $baseNamespace) {
                $this->assertRefused(static fn () => MakeCommands::register(new CommandRegistry(), $root, $baseNamespace));
            }
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testConcurrentProcessesPublishExactlyOneFileAndLeaveNoTemporaryFile(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $root = TemporaryProject::create();
            try {
                $startAt = (string) (microtime(true) + 1.5);
                $processes = [];
                for ($child = 0; $child < 4; $child++) {
                    $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/Support/write-once.php', $root, $startAt], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                    if (!is_resource($process)) {
                        throw new RuntimeException('A writer process could not be started.');
                    }
                    $processes[] = [$process, $pipes];
                }
                $results = [];
                foreach ($processes as [$process, $pipes]) {
                    $results[] = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                    self::assertSame(0, proc_close($process));
                }
                sort($results);

                self::assertSame([GenerationException::class, GenerationException::class, GenerationException::class, 'created'], $results);
                $directory = $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Race' . DIRECTORY_SEPARATOR . 'Queue' . DIRECTORY_SEPARATOR . 'Job';
                self::assertSame(['ContendedHandler.php'], array_values(array_diff((array) scandir($directory), ['.', '..'])));
                self::assertSame(
                    (new CodeGenerator())->generate(GeneratorKind::JOB, 'Contended', 'Race')->contents,
                    file_get_contents($directory . DIRECTORY_SEPARATOR . 'ContendedHandler.php'),
                );
            } finally {
                TemporaryProject::remove($root);
            }
        }
    }

    public function testDirectGeneratedFilesCannotLeaveTheRoot(): void
    {
        foreach (['../x.php', 'a/../../x.php', '/x.php', 'C:/x.php', 'a\\x.php', "a/\u{0000}.php", 'a/x.php.', 'a/NUL.php', 'a/x.phtml', 'a//x.php', './x.php'] as $path) {
            try {
                new GeneratedFile($path, '<?php');
                self::fail('Path accepted: ' . $path);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @param callable(): mixed $operation */
    private function assertRefused(callable $operation): void
    {
        try {
            $operation();
        } catch (GenerationException) {
            $this->addToAssertionCount(1);

            return;
        }
        self::fail('The operation was not refused.');
    }

    /** @return list<string> */
    private static function temporaryFiles(string $directory): array
    {
        return array_values(array_filter((array) scandir($directory), static fn ($entry): bool => is_string($entry) && str_starts_with($entry, '.gtgen-')));
    }

    private static function createDirectoryLink(string $target, string $link): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            // A junction needs no symbolic-link privilege, so it is the link a Windows user can always create.
            exec('cmd /c mklink /J ' . escapeshellarg($link) . ' ' . escapeshellarg($target) . ' 2>NUL', $output, $code);
            self::assertSame(0, $code, 'The junction fixture could not be created.');

            return;
        }
        self::assertTrue(symlink($target, $link));
    }

    private static function removeDirectoryLink(string $link): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            if (file_exists($link) || is_link($link)) {
                @rmdir($link);
            }

            return;
        }
        if (is_link($link)) {
            unlink($link);
        }
    }
}
