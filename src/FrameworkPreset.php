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
use Psr\Http\Server\MiddlewareInterface;

/** Creates an explicit Core + HTTP composition without loading optional packages. */
final class FrameworkPreset
{
    /**
     * @param list<Module> $modules
     * @param list<ServiceProvider> $providers
     * @param list<MiddlewareInterface> $httpMiddleware
     * @param (callable(\GouveaTech\Http\Routing\Router, Container, ConfigRepository): void)|null $configureRoutes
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

        $core = new Application(
            $configuration ?? new ConfigRepository(),
            $container ?? new Container(),
            $environment ?? new Environment([]),
        );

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

        return new FrameworkApplication($core, $httpProvider);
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
