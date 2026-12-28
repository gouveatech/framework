# GouveaTech Framework

Curated Composer distribution and explicit application bootstrap for the GouveaTech PHP Framework.

Contains Core and HTTP wiring; application packages remain opt-in.

## Requirements

- PHP `>=8.1 <8.6` (PHP 8.1 through 8.5)
- Composer 2
- Source-available license ([LICENSE](LICENSE))

## Installation

```sh
composer require gouveatech/framework
```

This installs Core, HTTP and what they need: the PSR interfaces and Nyholm PSR-7.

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
PSR-11 `ContainerInterface` in their constructors. A container belongs to one application only.

See [Installation](docs/INSTALLATION.md), [Integration](docs/INTEGRATION.md) and [Architecture](docs/ARCHITECTURE.md).

## Optional packages

MVC, Console, persistence, sessions, authentication, authorization, cache, events, logging, multitenancy, validation,
UI and assets are not automatically installed or instantiated. Add only the packages an application uses, then pass
their Core `ServiceProvider` or `Module` instances explicitly where those packages expose that contract. Composer
resolves package versions; Core validates module/provider contracts and ordering at bootstrap.

## Quality and security

The CI covers PHP 8.1–8.5 on Ubuntu and Windows with PHPUnit, PHPStan at maximum level, locked Composer audit, lint,
Code Audit and a runtime-only consumer installed from the zip archive and from Git. See
[Security](SECURITY.md) and the [Threat Model](docs/THREAT-MODEL.md).

## License

Starting with `v0.2.0`, this package is source-available under the MIT License, Commons Clause 1.0 and
GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, modification and
integration into commercial software and SaaS, and restricts selling or hosting the package itself or a
substantially equivalent derivative. Earlier releases (`v0.1.0`) remain under their original MIT terms. This is not an
OSI-approved open source license. See [LICENSE](LICENSE).
