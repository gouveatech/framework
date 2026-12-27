# GouveaTech Framework

Curated Composer distribution and explicit application bootstrap for the GouveaTech PHP Framework.

**Release candidate:** the code has passed an independent audit, but it is not yet a tagged or Packagist release.
It contains Core and HTTP wiring; application packages remain opt-in.

## Requirements

- PHP `>=8.1 <8.6` (PHP 8.1 through 8.5)
- Composer 2
- MIT license

## Candidate installation

Composer cannot install this package from Packagist yet. Clone this repository and install its development
dependencies to run the candidate checks:

```sh
composer install
composer check
```

`composer check` also installs the last commit in disposable runtime-only projects, from the zip archive and from Git,
and sends HTTP requests to one of them. Core, HTTP and their dependencies come from public stable Packagist versions.

The public installation command will be documented when a version is published.

## Minimal bootstrap

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Core\Container\Container;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use Psr\Http\Message\ServerRequestFactoryInterface;

$framework = FrameworkPreset::create(
    configureRoutes: static function (Router $router, Container $container): void {
        $responses = $container->get(ResponseFactory::class);
        $router->get('/health', static fn () => $responses->text('ok'));
    },
);

$framework->boot();
try {
    $requestFactory = $framework->core()->container()->get(ServerRequestFactoryInterface::class);
    $request = $requestFactory->createServerRequest('GET', 'https://example.test/health');
    $response = $framework->httpKernel()->handle($request);
    echo (string) $response->getBody();
} finally {
    $framework->shutdown();
}
```

The preset creates a fresh Core application, registers the HTTP provider and any explicitly passed modules/providers,
and returns before bootstrap. Call `boot()` deliberately. The default environment is empty; the preset does not read
process variables or superglobals. Services created by the container can ask for `ConfigRepository`, `Container` or the
PSR-11 `ContainerInterface` in their constructors. A container belongs to one application only. See [Installation](docs/INSTALLATION.md), [Integration](docs/INTEGRATION.md), and
[Architecture](docs/ARCHITECTURE.md).

## Optional packages

MVC, Console, persistence, sessions, authentication, authorization, cache, events, logging, multitenancy, validation,
UI and assets are not automatically installed or instantiated. Add only the packages an application uses, then pass
their Core `ServiceProvider` or `Module` instances explicitly where those packages expose that contract. Composer
resolves package versions; Core validates module/provider contracts and ordering at bootstrap.

## Quality and security

The CI targets PHP 8.1–8.5 on Ubuntu and Windows. The package includes PHPUnit, PHPStan at maximum level,
locked Composer audit, lint, a minimal runtime consumer, and Code Audit/git metadata checks. See
[Security](SECURITY.md) and the [Threat Model](docs/THREAT-MODEL.md).

## License

MIT. See [LICENSE](LICENSE).
