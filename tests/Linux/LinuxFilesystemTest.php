<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Tests\Linux;

use GouveaTech\Generators\Code\CodeGenerator;
use GouveaTech\Generators\Code\GeneratedFile;
use GouveaTech\Generators\Code\GeneratorKind;
use GouveaTech\Generators\Exception\GenerationException;
use GouveaTech\Generators\Filesystem\ProjectWriter;
use GouveaTech\Generators\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Physical filesystem cases that need Linux: symbolic links without a privilege, a FAT mount without hard links
 * (GT_GENERATORS_FAT_DIR) and permission bits. The CI job prepares them; outside Linux these tests fail loudly.
 */
final class LinuxFilesystemTest extends TestCase
{
    protected function setUp(): void
    {
        self::assertSame('Linux', PHP_OS_FAMILY, 'This suite runs only in the Linux filesystem job.');
    }

    public function testSymbolicLinkSegmentsAreRefusedWhereverTheyPoint(): void
    {
        $root = TemporaryProject::create();
        $outside = TemporaryProject::create();
        try {
            self::assertTrue(mkdir($root . '/inside'));
            self::assertTrue(symlink($outside, $root . '/src'));
            self::assertTrue(symlink($root . '/inside', $root . '/tests'));
            $writer = new ProjectWriter($root);
            $generator = new CodeGenerator();

            foreach ([$generator->generate(GeneratorKind::COMMAND, 'Escape'), $generator->generate(GeneratorKind::TEST, 'Inside')] as $file) {
                self::assertRefused(static fn () => $writer->assertWritable($file), 'Symbolic links');
                self::assertRefused(static fn () => $writer->write($file), 'Symbolic links');
            }
            self::assertSame([], self::entries($outside));
            self::assertSame([], self::entries($root . '/inside'));
        } finally {
            @unlink($root . '/src');
            @unlink($root . '/tests');
            TemporaryProject::remove($root);
            TemporaryProject::remove($outside);
        }
    }

    public function testSymbolicLinkTargetsAreNeverFollowed(): void
    {
        $root = TemporaryProject::create();
        $outside = TemporaryProject::create();
        try {
            $directory = $root . '/src/Console/Command';
            self::assertTrue(mkdir($directory, 0777, true));
            $victim = $outside . '/victim.php';
            self::assertNotFalse(file_put_contents($victim, 'outside content'));
            self::assertTrue(symlink($victim, $directory . '/PointingCommand.php'));
            self::assertTrue(symlink($outside . '/missing.php', $directory . '/DanglingCommand.php'));

            $writer = new ProjectWriter($root);
            foreach (['Pointing', 'Dangling'] as $name) {
                $file = (new CodeGenerator())->generate(GeneratorKind::COMMAND, $name);
                self::assertRefused(static fn () => $writer->assertWritable($file), 'already exists');
                self::assertRefused(static fn () => $writer->write($file), 'already exists');
            }
            self::assertSame('outside content', file_get_contents($victim));
            self::assertFileDoesNotExist($outside . '/missing.php');
            self::assertSame(['DanglingCommand.php', 'PointingCommand.php'], self::entries($directory));
        } finally {
            TemporaryProject::remove($root);
            TemporaryProject::remove($outside);
        }
    }

    public function testASymbolicLinkProjectRootIsRefused(): void
    {
        $root = TemporaryProject::create();
        $link = $root . '-link';
        try {
            self::assertTrue(symlink($root, $link));
            self::assertRefused(static fn () => new ProjectWriter($link), 'symbolic link');
        } finally {
            @unlink($link);
            TemporaryProject::remove($root);
        }
    }

    /** D4: on a filesystem without hard links the P1 refused every write with a misleading message. */
    #[Group('audit-074')]
    public function testAFilesystemWithoutHardLinksStillPublishesWithoutReplacement(): void
    {
        $mount = getenv('GT_GENERATORS_FAT_DIR');
        self::assertIsString($mount, 'GT_GENERATORS_FAT_DIR must name the FAT mount prepared by the CI job.');
        $root = $mount . '/project-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($root));
        try {
            self::assertFalse(@link(__FILE__, $root . '/probe.php'), 'The fixture must be a filesystem without hard links.');

            $file = (new CodeGenerator())->generate(GeneratorKind::JOB, 'Archive', 'Storage');
            $writer = new ProjectWriter($root);
            $writer->write($file);

            $target = $root . '/src/Storage/Queue/Job/ArchiveHandler.php';
            self::assertSame($file->contents, file_get_contents($target));
            self::assertSame(['ArchiveHandler.php'], self::entries(dirname($target)), 'No temporary file is left behind.');

            self::assertNotFalse(file_put_contents($target, 'owner content'));
            self::assertRefused(static fn () => $writer->write($file), 'already exists');
            self::assertSame('owner content', file_get_contents($target));
            self::assertSame(['ArchiveHandler.php'], self::entries(dirname($target)));
        } finally {
            TemporaryProject::remove($root);
        }
    }

    /** D5: a write that failed after creating directories left them behind. */
    #[Group('audit-074')]
    public function testAFailedWriteRemovesOnlyTheDirectoriesItCreated(): void
    {
        $root = TemporaryProject::create();
        $previous = umask(0222);
        try {
            self::assertTrue(mkdir($root . '/existing', 0777));
            self::assertTrue(chmod($root . '/existing', 0777));
            $writer = new ProjectWriter($root);

            // umask 0222 makes each new directory read-only, so creating the temporary file inside it fails.
            self::assertRefused(static fn () => $writer->write(new GeneratedFile('fresh/Example.php', '<?php')), 'temporary file');
            self::assertRefused(static fn () => $writer->write(new GeneratedFile('existing/fresh/Example.php', '<?php')), 'temporary file');

            self::assertSame(['existing'], self::entries($root), 'The new directory is removed and the existing one kept.');
            self::assertSame([], self::entries($root . '/existing'));
        } finally {
            umask($previous);
            TemporaryProject::remove($root);
        }
    }

    /** @param callable(): mixed $operation */
    private static function assertRefused(callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (GenerationException $failure) {
            self::assertStringContainsString($message, $failure->getMessage());

            return;
        }
        self::fail('The operation was not refused.');
    }

    /** @return list<string> */
    private static function entries(string $directory): array
    {
        $entries = array_values(array_diff((array) scandir($directory), ['.', '..']));
        sort($entries);

        return array_values(array_filter($entries, 'is_string'));
    }
}
