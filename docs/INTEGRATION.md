# Integration guide

## Build before boot

`FrameworkPreset::create()` returns a new `FrameworkApplication` in Core's `CREATED` state. It registers one HTTP
provider and the module/provider instances supplied by the application. Call `boot()` explicitly; Core performs
dependency validation and provider registration before it starts the application.

```php
$framework = FrameworkPreset::create(
    configuration: new ConfigRepository(['app' => ['name' => 'catalog']]),
    configureRoutes: static function (Router $router, Container $container, ConfigRepository $configuration): void {
        $responses = $container->get(ResponseFactory::class);
        $router->get('/health', static fn () => $responses->json([
            'application' => $configuration->string('app.name'),
            'status' => 'ok',
        ]));
    },
);

$framework->boot();
try {
    $response = $framework->httpKernel()->handle($request);
} finally {
    $framework->shutdown();
}
```

Use a PSR-7 request already created by the host or a PSR-17 factory. `HttpKernel::handle()` creates one Core
`HTTP_REQUEST` execution scope. `shutdown()` requires all request/work scopes to have completed.

The HTTP route configuration callback runs while the HTTP provider registers, before later providers register. Use it
to declare routes and capture HTTP-owned services such as `ResponseFactory`. Resolve services from an optional later
provider inside the route handler, after successful bootstrap, rather than during route declaration.

## Configuration and replacement

- Pass a `ConfigRepository`, `Container` and `Environment` explicitly when the host owns them.
- Services created by the container can ask for `ConfigRepository`, `Container`, PSR-11 `ContainerInterface` or Core's
  `Application` in their constructors and receive the ones of their own application.
- Use one container per application. `create()` throws `InvalidArgumentException` when the container was already given to
  another application, or when it holds a `ConfigRepository` other than the one passed in `configuration`.
- The default `Environment` is an empty immutable object. If process environment values are required, the host must
  select and pass them explicitly.
- Pass `psr17Factory` to use your own PSR-17 implementation: one object that implements the six PSR-17 interfaces. It is
  checked at boot. Alternatively, pre-register the shared PSR-17 factory under the six PSR factory interfaces in the supplied Core `Container`.
  The HTTP provider validates that all registered interfaces resolve to one object and preserves it.
- Optional providers may resolve application-owned services registered in the supplied container. Register providers
  before `boot()` and use each provider's documented IDs/dependencies.
- `modules` and `providers` must be lists of actual Core contract instances. Class names are never scanned or
  instantiated by Framework.

## Optional modules

Install optional packages independently. A package being present in `vendor/` does not activate it. Pass its
`ServiceProvider` or `Module` object in `providers:` or `modules:`. Core topologically orders provider dependencies
and rejects missing providers, duplicates and cycles during bootstrap. Module configuration and version checks are
handled by Core.

```php
$framework = FrameworkPreset::create(
    providers: [
        new MvcServiceProvider(new MvcConfiguration([$trustedViewDirectory])),
        new ConsoleServiceProvider($commandRegistry, '0.1.0'),
    ],
);
```

Only install optional packages the application needs. `suggest` entries in Composer are guidance, not runtime
requirements. Authentication, authorization, CSRF, tenant resolution and persistence still require application-owned
configuration and adapters.

## Failure handling

Invalid input lists are rejected before a Core application is assembled. Missing provider/module dependencies and
provider registration failures are rejected by Core bootstrap. A failed bootstrap stays in Core's `FAILED` state;
do not retry that application instance. Create a new application after fixing configuration. The HTTP provider's
default error handling is non-debug; enabling debug output is an explicit application decision.

Keep `boot()` outside the `try`/`finally` that calls `shutdown()`. After a failed boot Core has already released the
providers that had started and closed the container, and `shutdown()` throws `InvalidApplicationStateException`, which
would hide the original error.

Pass `reporter` to record request failures. It receives the exception, while the client receives a generic response:

```php
$framework = FrameworkPreset::create(
    providers: [new LoggingServiceProvider($logs)],
    reporter: static function (\Throwable $failure) use ($logs): void {
        $logs->error('Request failed.', ['exception' => $failure]);
    },
);
```

## Synthetic example

Run `php examples/minimal.php` from the repository root after `composer install`. It creates an in-memory PSR-7
request and response and uses no database, credentials, real customer data or network server.
