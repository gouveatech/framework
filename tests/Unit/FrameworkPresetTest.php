<?php

declare(strict_types=1);

namespace GouveaTech\Framework\Tests\Unit;

use GouveaTech\Core\Application\ApplicationState;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Exception\BootstrapException;
use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;

final class FrameworkPresetTest extends TestCase
{
    public function test_each_preset_creates_independent_core_state(): void
    {
        $first = FrameworkPreset::create();
        $second = FrameworkPreset::create();

        self::assertNotSame($first->core(), $second->core());
        self::assertNotSame($first->core()->container(), $second->core()->container());
        self::assertNotSame($first->core()->configuration(), $second->core()->configuration());
        self::assertNotSame($first->core()->environment(), $second->core()->environment());
    }

    public function test_boot_is_explicit_and_serves_a_psr_request(): void
    {
        $configuration = new ConfigRepository(['app' => ['name' => 'synthetic']]);
        $framework = FrameworkPreset::create(
            configuration: $configuration,
            configureRoutes: static function (Router $router, Container $container, ConfigRepository $settings): void {
                self::assertSame('synthetic', $settings->string('app.name'));
                $responses = $container->get(ResponseFactory::class);
                self::assertInstanceOf(ResponseFactory::class, $responses);
                $router->get('/health', static fn (): \Psr\Http\Message\ResponseInterface => $responses->text('ok'));
            },
        );

        self::assertSame(ApplicationState::CREATED, $framework->state());
        self::assertFalse($framework->core()->environment()->has('APP_ENV'));
        $framework->boot();

        try {
            $requestFactory = $framework->core()->container()->get(ServerRequestFactoryInterface::class);
            self::assertInstanceOf(ServerRequestFactoryInterface::class, $requestFactory);
            $response = $framework->httpKernel()->handle($requestFactory->createServerRequest('GET', 'https://example.test/health'));
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('ok', (string) $response->getBody());
            self::assertSame(ApplicationState::RUNNING, $framework->state());
        } finally {
            $framework->shutdown();
        }

        self::assertSame(ApplicationState::STOPPED, $framework->state());
    }

    public function test_supplied_container_and_shared_psr17_factory_are_preserved(): void
    {
        $container = new Container();
        $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
        foreach ([
            RequestFactoryInterface::class,
            ResponseFactoryInterface::class,
            ServerRequestFactoryInterface::class,
            StreamFactoryInterface::class,
            UploadedFileFactoryInterface::class,
            UriFactoryInterface::class,
        ] as $contract) {
            $container->instance($contract, $factory);
        }

        $framework = FrameworkPreset::create(container: $container);
        $framework->boot();
        try {
            self::assertSame($container, $framework->core()->container());
            self::assertSame($factory, $container->get(ServerRequestFactoryInterface::class));
            self::assertSame($factory, $container->get(ResponseFactoryInterface::class));
        } finally {
            $framework->shutdown();
        }
    }

    public function test_invalid_module_provider_and_middleware_lists_are_rejected_before_boot(): void
    {
        try {
            (new \ReflectionMethod(FrameworkPreset::class, 'create'))->invokeArgs(null, ['modules' => ['not-a-module']]);
            self::fail('A non-module entry must be rejected.');
        } catch (\InvalidArgumentException $failure) {
            self::assertStringContainsString('modules', $failure->getMessage());
        }

        try {
            (new \ReflectionMethod(FrameworkPreset::class, 'create'))->invokeArgs(null, ['providers' => ['not-a-provider']]);
            self::fail('A non-provider entry must be rejected.');
        } catch (\InvalidArgumentException $failure) {
            self::assertStringContainsString('providers', $failure->getMessage());
        }

        try {
            (new \ReflectionMethod(FrameworkPreset::class, 'create'))->invokeArgs(null, ['modules' => ['key' => new FrameworkModuleFixture()]]);
            self::fail('Associative module arrays must be rejected.');
        } catch (\InvalidArgumentException $failure) {
            self::assertStringContainsString('list', $failure->getMessage());
        }

        try {
            (new \ReflectionMethod(FrameworkPreset::class, 'create'))->invokeArgs(null, ['httpMiddleware' => [new \stdClass()]]);
            self::fail('A middleware entry without the PSR-15 contract must be rejected.');
        } catch (\InvalidArgumentException $failure) {
            self::assertStringContainsString(MiddlewareInterface::class, $failure->getMessage());
        }
    }

    public function test_missing_provider_dependency_fails_closed(): void
    {
        $provider = new class implements ServiceProvider {
            public function id(): string
            {
                return 'tests.requires-missing';
            }

            public function dependencies(): array
            {
                return ['tests.not-installed'];
            }

            public function register(Container $container, ConfigRepository $configuration): void
            {
            }

            public function boot(\GouveaTech\Core\Application\Application $application): void
            {
            }

            public function shutdown(\GouveaTech\Core\Application\Application $application): void
            {
            }
        };

        $framework = FrameworkPreset::create(providers: [$provider]);
        try {
            $framework->boot();
            self::fail('Core must reject a missing provider dependency.');
        } catch (BootstrapException) {
            self::assertSame(ApplicationState::FAILED, $framework->state());
        }
    }
}

final class FrameworkModuleFixture implements Module
{
    public function metadata(): \GouveaTech\Core\Module\ModuleMetadata
    {
        return new \GouveaTech\Core\Module\ModuleMetadata('tests.fixture', '0.1.0');
    }

    public function configuration(): array
    {
        return [];
    }

    public function providers(): array
    {
        return [];
    }
}
