<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Filesystem;

use GouveaTech\Generators\Code\GeneratedFile;
use GouveaTech\Generators\Exception\GenerationException;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use GouveaTech\Generators\Tests\Support\TemporaryProject;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ProjectWriterTest extends TestCase
{
    public function testWritesTheCompleteFileInsideTheProject(): void
    {
        $root = TemporaryProject::create();
        try {
            $contents = "<?php\n\ndeclare(strict_types=1);\n\nfinal class Example {}\n";
            (new ProjectWriter($root))->write(new GeneratedFile('src/Example.php', $contents));

            self::assertSame($contents, file_get_contents($root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Example.php'));
            self::assertFileDoesNotExist($root . DIRECTORY_SEPARATOR . 'Example.php');
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testExistingFilesAreNeverOverwritten(): void
    {
        $root = TemporaryProject::create();
        try {
            $directory = $root . DIRECTORY_SEPARATOR . 'src';
            self::assertTrue(mkdir($directory));
            $target = $directory . DIRECTORY_SEPARATOR . 'Existing.php';
            self::assertNotFalse(file_put_contents($target, 'owner content'));

            try {
                (new ProjectWriter($root))->write(new GeneratedFile('src/Existing.php', 'replacement content'));
                self::fail('An existing target was overwritten.');
            } catch (GenerationException) {
                self::assertSame('owner content', file_get_contents($target));
            }
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testAFileInTheDirectoryChainFailsWithoutWritingOutsideTheProject(): void
    {
        $root = TemporaryProject::create();
        try {
            self::assertNotFalse(file_put_contents($root . DIRECTORY_SEPARATOR . 'database', 'keep'));

            try {
                (new ProjectWriter($root))->write(new GeneratedFile('database/migrations/20260102030405_create_users.php', '<?php'));
                self::fail('A non-directory path segment was accepted.');
            } catch (GenerationException) {
                self::assertSame('keep', file_get_contents($root . DIRECTORY_SEPARATOR . 'database'));
                self::assertFileDoesNotExist($root . DIRECTORY_SEPARATOR . 'migrations');
            }
        } finally {
            TemporaryProject::remove($root);
        }
    }

    public function testGeneratedFileRejectsTraversalAndNonPhpPaths(): void
    {
        foreach (['../Outside.php', 'src/../../Outside.php', 'C:/Outside.php', 'src\\Outside.php', 'src/file.txt'] as $path) {
            $this->assertThrows(static fn () => new GeneratedFile($path, '<?php'), InvalidArgumentException::class, 'Invalid generated path was accepted: ' . $path);
        }
    }

    public function testRootMustBeAnExistingDirectory(): void
    {
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-generators-missing-' . bin2hex(random_bytes(10));
        $this->assertThrows(static fn () => new ProjectWriter($missing), GenerationException::class, 'A missing project root was accepted.');
    }

    /** @param callable(): mixed $operation
     *  @param class-string<Throwable> $expected
     */
    private function assertThrows(callable $operation, string $expected, string $message): void
    {
        try {
            $operation();
        } catch (Throwable $failure) {
            self::assertInstanceOf($expected, $failure);

            return;
        }

        self::fail($message);
    }
}
