# GouveaTech Framework

Curated Composer distribution and explicit application bootstrap for the GouveaTech PHP Framework.

**P1 candidate:** this repository has functional code for independent audit. It is not yet a tagged or Packagist
release. The first implementation contains Core and HTTP wiring; application packages remain opt-in.

## Requirements

- PHP `>=8.1 <8.6` (PHP 8.1 through 8.5)
- Composer 2
- MIT license

## Candidate installation

During P1/P2, Composer cannot install this package from Packagist. Clone this repository and install its development
dependencies to run the candidate checks:

```sh
composer install
composer check
```

`composer check` also creates an isolated runtime-only consumer. That consumer uses this checkout only as the
Framework candidate; Core, HTTP and their transitive dependencies resolve from public stable Packagist versions.
It does not add a local repository to this package's Composer metadata.

After an independently approved P2 and the authorized P3/P4 publication, the installation instructions will be
updated with the stable public command.

## Minimal bootstrap

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use Psr\Http\Message\ServerRequestFactoryInterface;

$framework = FrameworkPreset::create(
    configureRoutes: static function (Router $router, \GouveaTech\Core\Container\Container $container, \GouveaTech\Core\Config\ConfigRepository $configuration): void {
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
process variables or superglobals. See [Installation](docs/INSTALLATION.md), [Integration](docs/INTEGRATION.md), and
[Architecture](docs/ARCHITECTURE.md).

## Optional packages

MVC, Console, persistence, sessions, authentication, authorization, cache, events, logging, multitenancy, validation,
UI and assets are not automatically installed or instantiated. Add only the packages an application uses, then pass
their Core `ServiceProvider` or `Module` instances explicitly where those packages expose that contract. Composer
resolves package versions; Core validates module/provider contracts and ordering at bootstrap.

## Quality and security

The CI candidate targets PHP 8.1–8.5 on Ubuntu and Windows. The package includes PHPUnit, PHPStan at maximum level,
locked Composer audit, lint, a minimal runtime consumer, and Code Audit/git metadata checks. See
[Security](SECURITY.md) and the [Threat Model](docs/THREAT-MODEL.md).

## License

MIT. See [LICENSE](LICENSE).
