<?php

declare(strict_types=1);

namespace GouveaTech\Framework;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Http\Provider\HttpServiceProvider;
use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Psr\Http\Server\MiddlewareInterface;

/**
 * Creates an explicit Core + HTTP composition without loading optional packages.
 *
 * The container receives the application's own `Application`, `ConfigRepository`, `Container` and PSR-11
 * `ContainerInterface`. Core does not register them, and its autowiring would build new, empty instances for any
 * service that asks for the configuration or the container.
 */
final class FrameworkPreset
{
    /**
     * @param list<Module> $modules
     * @param list<ServiceProvider> $providers
     * @param list<MiddlewareInterface> $httpMiddleware
     * @param (callable(\GouveaTech\Http\Routing\Router, Container, ConfigRepository): void)|null $configureRoutes
     * @param (callable(\Throwable): void)|null $reporter receives every failure answered by the HTTP error handler
     * @param object|null $psr17Factory one object that implements the six PSR-17 interfaces; checked at boot
     *
     * @throws InvalidArgumentException when an entry is invalid, or when the container belongs to another application
     *                                  or already holds a different configuration or container
     */
    public static function create(
        ?ConfigRepository $configuration = null,
        ?Container $container = null,
        ?Environment $environment = null,
        array $modules = [],
        array $providers = [],
        ?callable $configureRoutes = null,
        array $httpMiddleware = [],
        bool $debug = false,
        ?callable $reporter = null,
        ?object $psr17Factory = null,
    ): FrameworkApplication {
        self::assertObjects($modules, Module::class, 'modules');
        self::assertObjects($providers, ServiceProvider::class, 'providers');
        self::assertObjects($httpMiddleware, MiddlewareInterface::class, 'http middleware');

        $configuration ??= new ConfigRepository();
        $container ??= new Container();
        if ($container->has(Application::class)) {
            // A failed boot closes its container, which would take down the other application.
            throw new InvalidArgumentException('The container already belongs to another application.');
        }
        self::assertSameEntry($container, ConfigRepository::class, $configuration);
        self::assertSameEntry($container, Container::class, $container);

        $core = new Application($configuration, $container, $environment ?? new Environment([]));

        foreach ($modules as $module) {
            $core->addModule($module);
        }

        $httpProvider = new HttpServiceProvider(
            configureRoutes: $configureRoutes,
            middleware: $httpMiddleware,
            debug: $debug,
            reporter: $reporter,
            psr17Factory: $psr17Factory,
        );
        $core->registerProvider($httpProvider);
        foreach ($providers as $provider) {
            $core->registerProvider($provider);
        }

        // Last, so that a rejected module or provider leaves the supplied container unclaimed.
        $container->instance(Application::class, $core);
        foreach ([
            ConfigRepository::class => $configuration,
            Container::class => $container,
            ContainerInterface::class => $container,
        ] as $id => $service) {
            if (!$container->has($id)) {
                $container->instance($id, $service);
            }
        }

        return new FrameworkApplication($core, $httpProvider);
    }

    /** @param class-string $id */
    private static function assertSameEntry(Container $container, string $id, object $expected): void
    {
        if ($container->has($id) && $container->get($id) !== $expected) {
            throw new InvalidArgumentException("The container already has a different entry for {$id}.");
        }
    }

    /**
     * @param array<array-key, mixed> $objects
     * @param class-string $expectedType
     */
    private static function assertObjects(array $objects, string $expectedType, string $label): void
    {
        if (!array_is_list($objects)) {
            throw new InvalidArgumentException("Framework {$label} must be provided as a list.");
        }

        foreach ($objects as $object) {
            if (!$object instanceof $expectedType) {
                throw new InvalidArgumentException("Every framework {$label} entry must implement {$expectedType}.");
            }
        }
    }
}
