<?php

declare(strict_types=1);

// Functional proof of gouveatech/framework as installed from Packagist. It lives outside the release tag and runs in a
// disposable runtime-only consumer. RELEASE_VERSION and RELEASE_SHA name the expected package. Synthetic data only.

require getcwd() . '/vendor/autoload.php';

use Composer\InstalledVersions;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Framework\FrameworkApplication;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use Nyholm\Psr7\Factory\Psr17Factory;

final class Greeting
{
    public function __construct(private readonly ConfigRepository $configuration)
    {
    }

    public function text(): string
    {
        return 'Hello from ' . $this->configuration->string('app.name');
    }
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAILED: {$message}\n");
        exit(1);
    }
    echo "ok: {$message}\n";
}

function refuses(Closure $action, string $exception): bool
{
    try {
        $action();
    } catch (Throwable $failure) {
        return $failure instanceof $exception;
    }

    return false;
}

function application(string $name, ?Closure $reporter = null): FrameworkApplication
{
    return FrameworkPreset::create(
        configuration: new ConfigRepository(['app' => ['name' => $name]]),
        configureRoutes: static function (Router $router, Container $container): void {
            $responses = $container->get(ResponseFactory::class);
            $container->bind(Greeting::class);
            $router->get('/', static fn () => $responses->text($container->get(Greeting::class)->text()));
            $router->get('/failure', static fn () => throw new RuntimeException('synthetic secret'));
        },
        reporter: $reporter,
    );
}

/** @return array{int, string} */
function get(FrameworkApplication $application, string $path): array
{
    $response = $application->httpKernel()->handle((new Psr17Factory())->createServerRequest('GET', 'https://example.test' . $path));

    return [$response->getStatusCode(), (string) $response->getBody()];
}

check(InstalledVersions::getPrettyVersion('gouveatech/framework') === 'v' . getenv('RELEASE_VERSION'), 'expected version is installed');
check(InstalledVersions::getReference('gouveatech/framework') === getenv('RELEASE_SHA'), 'expected commit is installed');
$packages = array_values(array_diff(InstalledVersions::getInstalledPackages(), [InstalledVersions::getRootPackage()['name']]));
$packages = array_values(array_filter($packages, static fn (string $name): bool => InstalledVersions::getVersion($name) !== null));
sort($packages);
check($packages === [
    'gouveatech/core', 'gouveatech/framework', 'gouveatech/http', 'nyholm/psr7', 'nyholm/psr7-server', 'psr/container',
    'psr/http-factory', 'psr/http-message', 'psr/http-server-handler', 'psr/http-server-middleware',
], 'only the runtime packages are installed');

$reported = [];
$alpha = application('Alpha', static function (Throwable $failure) use (&$reported): void {
    $reported[] = $failure->getMessage();
});
$beta = application('Beta');
check(refuses(static fn () => $alpha->httpKernel(), RuntimeException::class), 'there is no kernel before boot');
$alpha->boot();
$beta->boot();
check(get($alpha, '/') === [200, 'Hello from Alpha'] && get($beta, '/') === [200, 'Hello from Beta'], 'each application uses its own configuration');
check(get($alpha, '/missing')[0] === 404, 'unknown route is 404');
[$status, $body] = get($alpha, '/failure');
check($status === 500 && !str_contains($body, 'synthetic') && $reported === ['synthetic secret'], 'failure is reported and hidden from the client');
check(
    refuses(static fn () => FrameworkPreset::create(container: $beta->core()->container()), InvalidArgumentException::class),
    'a container cannot be shared',
);
$alpha->shutdown();
check(refuses(static fn () => $alpha->httpKernel(), RuntimeException::class), 'there is no kernel after shutdown');
check(get($beta, '/') === [200, 'Hello from Beta'], 'the other application is not affected');
$beta->shutdown();
