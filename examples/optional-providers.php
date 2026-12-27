<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\Core\ConsoleServiceProvider;
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Module\ModuleMetadata;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Events\Core\EventsServiceProvider;
use GouveaTech\Framework\FrameworkPreset;
use Psr\EventDispatcher\EventDispatcherInterface;

final class DemoEventsModule implements Module
{
    public function metadata(): ModuleMetadata
    {
        return new ModuleMetadata('demo.events', '0.1.0');
    }

    public function configuration(): array
    {
        return ['demo' => ['events' => 'enabled']];
    }

    public function providers(): array
    {
        return [new EventsServiceProvider()];
    }
}

final class RequiresConsoleProvider implements ServiceProvider
{
    public function id(): string
    {
        return 'demo.requires-console';
    }

    public function dependencies(): array
    {
        return ['gouveatech.console'];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        if (!$container->has(CommandRegistry::class)) {
            throw new RuntimeException('Console did not register before its dependent provider.');
        }
    }

    public function boot(Application $application): void
    {
    }

    public function shutdown(Application $application): void
    {
    }
}

$framework = FrameworkPreset::create(
    modules: [new DemoEventsModule()],
    providers: [
        new ConsoleServiceProvider(new CommandRegistry(), '0.1.0'),
        new RequiresConsoleProvider(),
    ],
);

$framework->boot();
try {
    $container = $framework->core()->container();
    if (!$container->has(CommandRegistry::class) || !$container->has(EventDispatcherInterface::class)) {
        throw new RuntimeException('An explicitly registered optional provider is unavailable.');
    }
    if ($framework->core()->configuration()->get('demo.events') !== 'enabled') {
        throw new RuntimeException('The explicit module configuration was not merged.');
    }

    echo "Optional providers and module configuration loaded.\n";
} finally {
    $framework->shutdown();
}
