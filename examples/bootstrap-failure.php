<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Exception\BootstrapException;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Framework\FrameworkPreset;

$missingDependency = new class implements ServiceProvider {
    public function id(): string
    {
        return 'demo.requires-uninstalled-provider';
    }

    public function dependencies(): array
    {
        return ['demo.optional-provider-not-installed'];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
    }

    public function boot(Application $application): void
    {
    }

    public function shutdown(Application $application): void
    {
    }
};

$framework = FrameworkPreset::create(providers: [$missingDependency]);
try {
    $framework->boot();
    throw new RuntimeException('The missing dependency unexpectedly booted.');
} catch (BootstrapException) {
    echo "Bootstrap failed closed; create a new application after correcting the provider list.\n";
}
