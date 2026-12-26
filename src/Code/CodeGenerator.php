<?php

declare(strict_types=1);

namespace GouveaTech\Generators\Code;

use DateTimeImmutable;
use DateTimeZone;
use GouveaTech\Generators\Exception\GenerationException;

final class CodeGenerator
{
    /** Authorization accepts rule names matching [a-z][a-z0-9_.-]{0,63}. */
    private const MAX_POLICY_NAME_LENGTH = 64;

    private readonly string $baseNamespace;

    /** @var list<string> */
    private readonly array $sourceSegments;

    public function __construct(string $baseNamespace = 'App', string $sourceDirectory = 'src')
    {
        $this->baseNamespace = self::validateNamespace($baseNamespace, 'The base namespace is invalid.');
        $this->sourceSegments = self::validateRelativeDirectory($sourceDirectory);
    }

    public function generate(
        GeneratorKind $kind,
        string $name,
        ?string $namespaceSuffix = null,
        ?string $migrationVersion = null,
    ): GeneratedFile {
        self::validateClassIdentifier($name, 'The name must be a PHP class identifier beginning with an uppercase ASCII letter.');
        if (strlen($name) > 64) {
            throw new GenerationException('Names cannot exceed 64 ASCII characters.');
        }

        $suffixSegments = $namespaceSuffix === null || $namespaceSuffix === ''
            ? []
            : explode('\\', self::validateNamespace($namespaceSuffix, 'The namespace suffix is invalid.'));
        foreach ($suffixSegments as $segment) {
            self::validatePortablePathSegment($segment);
        }

        if ($kind === GeneratorKind::MIGRATION) {
            return $this->migration($name, $migrationVersion);
        }
        if ($migrationVersion !== null) {
            throw new GenerationException('A migration version can only be used with make:migration.');
        }

        [$namespaceParts, $directoryParts, $className, $template] = $this->definition($kind, $name, $suffixSegments);
        if ($kind === GeneratorKind::POLICY && strlen(self::snakeCase($name) . '_policy') > self::MAX_POLICY_NAME_LENGTH) {
            throw new GenerationException('The policy name is too long: the Authorization rule name is limited to 64 characters.');
        }
        $namespace = implode('\\', $namespaceParts);
        $subjectNamespace = implode('\\', [...explode('\\', $this->baseNamespace), ...$suffixSegments, $name]);
        $relativePath = implode('/', [...$directoryParts, $className . '.php']);
        $contents = $this->file($namespace, $template($className, self::snakeCase($name), $subjectNamespace));

        return new GeneratedFile($relativePath, $contents);
    }

    /**
     * @param list<string> $suffixSegments
     * @return array{list<string>, list<string>, string, callable(string, string, string): string}
     */
    private function definition(GeneratorKind $kind, string $name, array $suffixSegments): array
    {
        /** @var array<string, array{list<string>, string, callable(string, string, string): string}> $definitions */
        $definitions = [
            'controller' => [['Controller'], 'Controller', static fn (string $class, string $slug, string $subject): string => self::controllerTemplate($class)],
            'repository' => [['Repository'], 'Repository', static fn (string $class, string $slug, string $subject): string => self::repositoryTemplate($class)],
            'validator' => [['Validator'], 'Validator', static fn (string $class, string $slug, string $subject): string => self::validatorTemplate($class)],
            'policy' => [['Authorization', 'Policy'], 'Policy', static fn (string $class, string $slug, string $subject): string => self::policyTemplate($class, $slug)],
            'component' => [['Component'], 'Component', static fn (string $class, string $slug, string $subject): string => self::componentTemplate($class)],
            'job' => [['Queue', 'Job'], 'Handler', static fn (string $class, string $slug, string $subject): string => self::jobTemplate($class)],
            'command' => [['Console', 'Command'], 'Command', static fn (string $class, string $slug, string $subject): string => self::commandTemplate($class)],
            'test' => [['Unit'], 'Test', static fn (string $class, string $slug, string $subject): string => self::testTemplate($class, $subject)],
            'migration' => [[], '', static fn (string $class, string $slug, string $subject): string => throw new GenerationException('Migration generation requires a version.')],
        ];
        $definition = $definitions[$kind->value] ?? throw new GenerationException('The requested generator is unavailable.');
        [$kindSegments, $classSuffix, $template] = $definition;

        $isTest = $kind === GeneratorKind::TEST;
        $namespaceBase = explode('\\', $this->baseNamespace);
        if ($isTest) {
            $namespaceBase[] = 'Tests';
        }
        $namespaceParts = [...$namespaceBase, ...$suffixSegments, ...$kindSegments];
        $directoryParts = $isTest ? ['tests'] : $this->sourceSegments;
        $directoryParts = [...$directoryParts, ...$suffixSegments, ...$kindSegments];
        $className = $name . $classSuffix;
        self::validateClassIdentifier($className, 'The generated class name is invalid.');

        return [$namespaceParts, $directoryParts, $className, $template];
    }

    private function migration(string $name, ?string $version): GeneratedFile
    {
        if ($version === null || preg_match('/\A[0-9]{14}\z/D', $version) !== 1) {
            throw new GenerationException('Migrations require --migration-version in YYYYMMDDHHMMSS UTC form.');
        }
        $timestamp = DateTimeImmutable::createFromFormat('!YmdHis', $version, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($timestamp === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new GenerationException('The migration version is not a valid UTC date and time.');
        }

        $slug = self::snakeCase($name);
        if (strlen($slug) > 176) {
            throw new GenerationException('The migration name is too long for the Persistence filename contract.');
        }
        $contents = "<?php\n\ndeclare(strict_types=1);\n\nuse GouveaTech\\DataLayer\\Connection;\nuse GouveaTech\\Persistence\\Migration\\MigrationInterface;\n\nreturn new class implements MigrationInterface {\n    public function up(Connection \$connection): void\n    {\n        throw new \\LogicException('Implement this migration before running it.');\n    }\n\n    public function down(Connection \$connection): void\n    {\n        throw new \\LogicException('Implement this migration before rolling it back.');\n    }\n};\n";

        return new GeneratedFile('database/migrations/' . $version . '_' . $slug . '.php', $contents);
    }

    private function file(string $namespace, string $body): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace " . $namespace . ";\n\n" . trim($body) . "\n";
    }

    private static function controllerTemplate(string $class): string
    {
        return "use GouveaTech\\Mvc\\Controller\\ControllerResponder;\nuse Psr\\Http\\Message\\ResponseInterface;\nuse Psr\\Http\\Message\\ServerRequestInterface;\n\nfinal class {$class}\n{\n    public function __construct(private readonly ControllerResponder \$responses)\n    {\n    }\n\n    /** @param array<string, string> \$parameters */\n    public function index(ServerRequestInterface \$request, array \$parameters): ResponseInterface\n    {\n        return \$this->responses->empty(501);\n    }\n}";
    }

    private static function repositoryTemplate(string $class): string
    {
        return "use GouveaTech\\DataLayer\\Connection;\n\nfinal class {$class}\n{\n    public function __construct(protected readonly Connection \$connection)\n    {\n    }\n}";
    }

    private static function validatorTemplate(string $class): string
    {
        return "use GouveaTech\\Validator\\Schema;\nuse GouveaTech\\Validator\\ValidationResult;\n\nfinal class {$class}\n{\n    /** @param array<mixed> \$data */\n    public function validate(array \$data): ValidationResult\n    {\n        return Schema::make([])->validate(\$data);\n    }\n}";
    }

    private static function policyTemplate(string $class, string $name): string
    {
        return "use GouveaTech\\Authorization\\Contract\\AuthorizationPolicyInterface;\nuse GouveaTech\\Authorization\\Decision\\AuthorizationVote;\nuse GouveaTech\\Authorization\\Request\\AuthorizationRequest;\n\nfinal class {$class} implements AuthorizationPolicyInterface\n{\n    public function name(): string\n    {\n        return '{$name}_policy';\n    }\n\n    public function supports(AuthorizationRequest \$request): bool\n    {\n        return false;\n    }\n\n    public function vote(AuthorizationRequest \$request): AuthorizationVote\n    {\n        return AuthorizationVote::ABSTAIN;\n    }\n}";
    }

    private static function componentTemplate(string $class): string
    {
        return "use GouveaTech\\Mvc\\View\\ComponentInterface;\nuse GouveaTech\\Mvc\\View\\RenderContext;\nuse InvalidArgumentException;\n\nfinal class {$class} implements ComponentInterface\n{\n    /** @param array<string, mixed> \$properties\n     *  @param array<string, string> \$slots\n     */\n    public function render(RenderContext \$context, array \$properties, array \$slots = []): string\n    {\n        \$title = \$properties['title'] ?? '';\n        if (!is_string(\$title)) {\n            throw new InvalidArgumentException('Component title must be a string.');\n        }\n\n        return '<div>' . \$context->text(\$title) . '</div>';\n    }\n}";
    }

    private static function jobTemplate(string $class): string
    {
        return "use GouveaTech\\Queues\\Contract\\JobHandlerInterface;\nuse GouveaTech\\Queues\\JobContext;\nuse LogicException;\n\nfinal class {$class} implements JobHandlerInterface\n{\n    /** @param array<string|int, mixed> \$payload */\n    public function handle(JobContext \$context, array \$payload): void\n    {\n        throw new LogicException('Implement this job handler before dispatching it.');\n    }\n}";
    }

    private static function commandTemplate(string $class): string
    {
        return "use GouveaTech\\Console\\CommandInterface;\nuse GouveaTech\\Console\\InputInterface;\nuse GouveaTech\\Console\\OutputInterface;\nuse LogicException;\n\nfinal class {$class} implements CommandInterface\n{\n    public function execute(InputInterface \$input, OutputInterface \$output): int\n    {\n        throw new LogicException('Implement this command before running it.');\n    }\n}";
    }

    private static function testTemplate(string $class, string $subject): string
    {
        return "use PHPUnit\\Framework\\TestCase;\n\nfinal class {$class} extends TestCase\n{\n    public function testSubjectClassIsAutoloadable(): void\n    {\n        self::assertTrue(class_exists(\\{$subject}::class));\n    }\n}";
    }

    private static function validateNamespace(string $namespace, string $error): string
    {
        if ($namespace === '' || str_starts_with($namespace, '\\') || str_ends_with($namespace, '\\')) {
            throw new GenerationException($error);
        }
        $segments = explode('\\', $namespace);
        foreach ($segments as $segment) {
            if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $segment) !== 1) {
                throw new GenerationException($error);
            }
            self::validatePortablePathSegment($segment);
        }
        try {
            $tokens = token_get_all('<?php namespace ' . $namespace . ';', TOKEN_PARSE);
            if ($tokens === []) {
                throw new GenerationException($error);
            }
        } catch (\ParseError) {
            throw new GenerationException($error);
        }

        return $namespace;
    }

    /** @return list<string> */
    private static function validateRelativeDirectory(string $directory): array
    {
        if ($directory === '' || str_starts_with($directory, '/') || str_contains($directory, '\\') || preg_match('/^[A-Za-z]:/', $directory) === 1) {
            throw new GenerationException('The source directory must be a portable project-relative path.');
        }
        $segments = explode('/', $directory);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new GenerationException('The source directory contains an invalid path segment.');
            }
            self::validatePortablePathSegment($segment);
        }

        return $segments;
    }

    private static function validatePortablePathSegment(string $segment): void
    {
        if ($segment === '' || preg_match('/[<>:"|?*\x00-\x1F]/', $segment) === 1 || preg_match('/[. ]$/', $segment) === 1) {
            throw new GenerationException('A namespace or path segment is not portable across Windows and Linux.');
        }
        $deviceName = strtoupper((string) preg_replace('/\..*$/', '', $segment));
        if (in_array($deviceName, ['CON', 'PRN', 'AUX', 'NUL', 'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9', 'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9'], true)) {
            throw new GenerationException('A namespace or path segment is a reserved Windows device name.');
        }
    }

    private static function validateClassIdentifier(string $identifier, string $error): void
    {
        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/D', $identifier) !== 1) {
            throw new GenerationException($error);
        }
        try {
            $tokens = token_get_all('<?php class ' . $identifier . ' {}', TOKEN_PARSE);
            if ($tokens === []) {
                throw new GenerationException($error);
            }
        } catch (\ParseError) {
            throw new GenerationException($error);
        }
    }

    private static function snakeCase(string $name): string
    {
        $withAcronyms = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $name);
        $withBoundaries = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $withAcronyms ?? $name);

        // ASCII-only lowercasing: strtolower() follows the C locale before PHP 8.2 (tr_TR maps I to a non-ASCII byte).
        return strtr($withBoundaries ?? $name, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }
}
