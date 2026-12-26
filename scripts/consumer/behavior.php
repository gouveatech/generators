<?php

declare(strict_types=1);

// Exercises the initial behaviour of the generated files in the disposable consumer, with the public contracts.
require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Authorization\Decision\AuthorizationVote;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\Console\BufferedOutput;
use GouveaTech\Console\ParsedInput;
use GouveaTech\DataLayer\Connection;
use GouveaTech\Mvc\Controller\ControllerResponder;
use GouveaTech\Mvc\View\ComponentRegistry;
use GouveaTech\Mvc\View\HtmlEscaper;
use GouveaTech\Mvc\View\RenderCoordinator;
use GouveaTech\Mvc\View\ViewPathResolver;
use GouveaTech\Mvc\View\ViewRenderer;
use GouveaTech\Queues\JobContext;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        fwrite(STDERR, "FAILED: {$label}\n");
        exit(1);
    }
    $checks++;
    echo "ok {$label}\n";
};
$throwsLogic = static function (callable $operation): bool {
    try {
        $operation();
    } catch (LogicException) {
        return true;
    }

    return false;
};
$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();

$psr = new Nyholm\Psr7\Factory\Psr17Factory();
$views = __DIR__ . '/views';
if (!is_dir($views) && !mkdir($views)) {
    exit(1);
}
file_put_contents($views . '/card.php', '<?= $context->component("orders", ["title" => "<script>alert(1)</script>\" onclick=\"x"]) ?>');
$renderer = new ViewRenderer(new ViewPathResolver([$views]), new ComponentRegistry(['orders' => new App\Billing\Component\OrdersComponent()]), new HtmlEscaper(), new RenderCoordinator());
$html = $renderer->renderWithoutLayout('card');
$check(!str_contains($html, '<script>') && !str_contains($html, '" onclick') && str_contains($html, '&lt;script&gt;'), 'component escapes its title');

$controller = new App\Billing\Controller\OrdersController(new ControllerResponder($renderer, new GouveaTech\Http\Factory\ResponseFactory($psr, $psr)));
$response = $controller->index($psr->createServerRequest('GET', '/orders'), []);
$check($response->getStatusCode() === 501 && (string) $response->getBody() === '', 'controller answers 501 with an empty body');

$policy = new App\Billing\Authorization\Policy\OrdersPolicy();
$request = $blank(AuthorizationRequest::class);
$check(preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/D', $policy->name()) === 1, 'policy name follows the Authorization contract');
$check($policy->supports($request) === false && $policy->vote($request) === AuthorizationVote::ABSTAIN, 'policy grants nothing by default');

$result = (new App\Billing\Validator\OrdersValidator())->validate(['email' => 'not-validated', 'role' => 'admin']);
$check($result->passes() && $result->validated() === [], 'validator invents no rule and passes no unvalidated field through');

$check($throwsLogic(static fn () => (new App\Billing\Queue\Job\OrdersHandler())->handle($blank(JobContext::class), [])), 'job handler refuses to run unimplemented');
$check($throwsLogic(static fn () => (new App\Billing\Console\Command\OrdersCommand())->execute($blank(ParsedInput::class), new BufferedOutput())), 'command refuses to run unimplemented');

$migration = require __DIR__ . '/database/migrations/20260102030405_create_orders.php';
$connection = $blank(Connection::class);
$check($throwsLogic(static fn () => $migration->up($connection)) && $throwsLogic(static fn () => $migration->down($connection)), 'migration refuses to run unimplemented');

$repository = new ReflectionClass(App\Billing\Repository\OrdersRepository::class);
$check(count($repository->getMethods()) === 1 && $repository->getConstructor() !== null, 'repository presumes no SQL or schema');

echo "{$checks} behaviour checks passed\n";
