<?php

declare(strict_types=1);

namespace GouveaTech\Framework\Tests\Unit;

use Closure;
use Fiber;
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Application\ApplicationState;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Exception\BootstrapException;
use GouveaTech\Core\Exception\InvalidApplicationStateException;
use GouveaTech\Core\Exception\ShutdownException;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Module\ModuleMetadata;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Framework\FrameworkApplication;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Provider\HttpServiceProvider;
use GouveaTech\Http\Routing\Router;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use stdClass;
use Throwable;

final class LifecycleTest extends TestCase
{
    public function test_a_provider_that_fails_to_boot_releases_the_ones_before_it_in_reverse_order(): void
    {
        $log = new EventLog();
        $framework = FrameworkPreset::create(providers: [
            new RecordingProvider('tests.first', $log),
            new RecordingProvider('tests.second', $log, dependencies: ['tests.first']),
            new RecordingProvider('tests.broken', $log, ['tests.second'], bootFailure: new RuntimeException('synthetic')),
            new RecordingProvider('tests.never', $log, ['tests.broken']),
        ]);

        $failure = self::bootFailure($framework);

        self::assertSame('tests.broken', $failure->providerId);
        self::assertSame('synthetic', $failure->getPrevious()?->getMessage());
        self::assertStringNotContainsString('synthetic', $failure->getMessage());
        self::assertSame([
            'register tests.first', 'register tests.second', 'register tests.broken', 'register tests.never',
            'boot tests.first', 'boot tests.second', 'boot tests.broken',
            'shutdown tests.broken', 'shutdown tests.second', 'shutdown tests.first',
        ], $log->entries);
    }

    /** @return iterable<string, array{Closure(): FrameworkApplication}> */
    public static function brokenCompositions(): iterable
    {
        $failing = static function (): never {
            throw new RuntimeException('synthetic');
        };
        yield 'routes' => [static fn (): FrameworkApplication => FrameworkPreset::create(configureRoutes: $failing)];
        yield 'provider register' => [static fn (): FrameworkApplication => FrameworkPreset::create(providers: [
            new RecordingProvider('tests.broken', new EventLog(), registerFailure: new RuntimeException('synthetic')),
        ])];
        yield 'provider cycle' => [static fn (): FrameworkApplication => FrameworkPreset::create(providers: [
            new RecordingProvider('tests.a', new EventLog(), ['tests.b']),
            new RecordingProvider('tests.b', new EventLog(), ['tests.a']),
        ])];
        yield 'incomplete PSR-17 factory' => [static fn (): FrameworkApplication => FrameworkPreset::create(psr17Factory: new stdClass())];
        yield 'conflicting PSR-17 factories' => [static function (): FrameworkApplication {
            $container = new Container();
            $container->instance(ResponseFactoryInterface::class, new Psr17Factory());

            return FrameworkPreset::create(container: $container, psr17Factory: new Psr17Factory());
        }];
        yield 'module of another Core version' => [static fn (): FrameworkApplication => FrameworkPreset::create(modules: [
            new SyntheticModule(new ModuleMetadata('tests.future', '1.0.0', coreConstraint: '^9.0.0')),
        ])];
        yield 'module without its dependency' => [static fn (): FrameworkApplication => FrameworkPreset::create(modules: [
            new SyntheticModule(new ModuleMetadata('tests.dependent', '1.0.0', dependencies: ['tests.absent' => '^1.0.0'])),
        ])];
    }

    /** @param Closure(): FrameworkApplication $compose */
    #[DataProvider('brokenCompositions')]
    public function test_a_failed_boot_leaves_nothing_usable(Closure $compose): void
    {
        $framework = $compose();
        self::bootFailure($framework);

        self::assertSame(ApplicationState::FAILED, $framework->state());
        foreach ([
            static fn (): mixed => $framework->httpKernel(),
            static fn (): mixed => $framework->core()->run(WorkUnitType::CLI_COMMAND, static fn (): bool => true),
            static fn () => $framework->boot(),
            static fn () => $framework->shutdown(),
        ] as $operation) {
            try {
                $operation();
                self::fail('A failed application must refuse every operation.');
            } catch (InvalidApplicationStateException $failure) {
                self::assertNotSame('', $failure->getMessage());
            }
        }
        $this->expectException(\Psr\Container\ContainerExceptionInterface::class);
        $framework->core()->container()->get(Application::class);
    }

    public function test_the_kernel_exists_only_while_running(): void
    {
        $framework = FrameworkPreset::create();
        self::assertKernelUnavailable($framework);
        $framework->boot();
        $kernel = $framework->httpKernel();
        $framework->shutdown();
        $framework->shutdown();
        self::assertSame(ApplicationState::STOPPED, $framework->state());
        self::assertKernelUnavailable($framework);

        // A kernel kept by the host is refused by Core as well.
        $this->expectException(InvalidApplicationStateException::class);
        $kernel->handle(new ServerRequest('GET', '/'));
    }

    public function test_a_handle_does_not_expose_the_kernel_of_another_application(): void
    {
        $provider = new HttpServiceProvider();
        $other = new Application();
        $other->registerProvider($provider);
        $other->boot();

        self::assertKernelUnavailable(new FrameworkApplication(new Application(), $provider));
        $other->shutdown();
    }

    public function test_shutdown_continues_after_a_provider_failure_and_reports_it(): void
    {
        $log = new EventLog();
        $framework = FrameworkPreset::create(providers: [
            new RecordingProvider('tests.first', $log),
            new RecordingProvider('tests.second', $log, ['tests.first'], shutdownFailure: new RuntimeException('synthetic')),
        ]);
        $framework->boot();

        try {
            $framework->shutdown();
            self::fail('The shutdown failure must be reported.');
        } catch (ShutdownException) {
            self::assertSame(['shutdown tests.second', 'shutdown tests.first'], array_slice($log->entries, -2));
            self::assertSame(ApplicationState::STOPPED, $framework->state());
        }
    }

    public function test_shutdown_is_refused_during_a_request_and_works_after_it(): void
    {
        $framework = null;
        $refused = false;
        $framework = FrameworkPreset::create(configureRoutes: static function (Router $router) use (&$framework, &$refused): void {
            $router->get('/', static function () use (&$framework, &$refused): ResponseInterface {
                try {
                    if ($framework instanceof FrameworkApplication) {
                        $framework->shutdown();
                    }
                } catch (InvalidApplicationStateException) {
                    $refused = true;
                }

                return (new Psr17Factory())->createResponse(204);
            });
        });
        $framework->boot();

        self::assertSame(204, $framework->httpKernel()->handle(new ServerRequest('GET', '/'))->getStatusCode());
        self::assertTrue($refused);
        self::assertSame(ApplicationState::RUNNING, $framework->state());
        $framework->shutdown();
    }

    public function test_applications_sharing_one_configuration_object_stay_independent(): void
    {
        $configuration = new ConfigRepository(['app' => ['name' => 'synthetic']]);
        $first = FrameworkPreset::create(configuration: $configuration);
        $second = FrameworkPreset::create(configuration: $configuration, modules: [
            new SyntheticModule(new ModuleMetadata('tests.late', '1.0.0'), ['late' => ['value' => 1]]),
        ]);
        $first->boot();

        // The configuration is frozen by now, so the module of the second one cannot change it.
        self::bootFailure($second);
        self::assertSame(ApplicationState::RUNNING, $first->state());
        self::assertFalse($configuration->has('late.value'));
        self::assertSame(404, $first->httpKernel()->handle(new ServerRequest('GET', '/'))->getStatusCode());
        $first->shutdown();
    }

    public function test_interleaved_requests_of_two_applications_keep_their_own_scopes(): void
    {
        $build = static function (string $name): FrameworkApplication {
            $container = new Container();
            $container->bind(RequestCounter::class, lifetime: Lifetime::SCOPED);
            $framework = FrameworkPreset::create(container: $container, configureRoutes: static function (Router $router, Container $container) use ($name): void {
                $responses = $container->get(ResponseFactory::class);
                self::assertInstanceOf(ResponseFactory::class, $responses);
                $router->get('/', static function () use ($container, $responses, $name): ResponseInterface {
                    $values = [];
                    for ($step = 0; $step < 3; $step++) {
                        $counter = $container->get(RequestCounter::class);
                        self::assertInstanceOf(RequestCounter::class, $counter);
                        $values[] = ++$counter->value;
                        Fiber::suspend();
                    }

                    return $responses->text($name . ':' . implode(',', $values));
                });
            });
            $framework->boot();

            return $framework;
        };
        $applications = [$build('a'), $build('b')];
        $fibers = [];
        foreach ([0, 1, 0, 1] as $index) {
            $kernel = $applications[$index]->httpKernel();
            $fibers[] = new Fiber(static fn (): string => (string) $kernel->handle(new ServerRequest('GET', '/'))->getBody());
        }
        foreach ($fibers as $fiber) {
            $fiber->start();
        }
        for ($step = 0; $step < 3; $step++) {
            foreach ($fibers as $fiber) {
                $fiber->resume();
            }
        }

        self::assertSame(['a:1,2,3', 'b:1,2,3', 'a:1,2,3', 'b:1,2,3'], array_map(static fn (Fiber $fiber): mixed => $fiber->getReturn(), $fibers));
        foreach ($applications as $application) {
            self::assertSame(0, $application->core()->container()->activeScopeCount());
            $application->shutdown();
        }
    }

    public function test_request_failures_are_reported_and_hidden_and_do_not_leak_scopes(): void
    {
        $reported = [];
        $framework = FrameworkPreset::create(
            configureRoutes: static function (Router $router): void {
                $router->get('/', static function (): never {
                    throw new RuntimeException('synthetic detail');
                });
            },
            reporter: static function (Throwable $failure) use (&$reported): void {
                $reported[] = $failure->getMessage();
            },
        );
        $framework->boot();
        $response = $framework->httpKernel()->handle(new ServerRequest('GET', '/'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('synthetic', (string) $response->getBody());
        self::assertSame(['synthetic detail'], $reported);
        self::assertSame(0, $framework->core()->container()->activeScopeCount());
        $framework->shutdown();
    }

    private static function bootFailure(FrameworkApplication $framework): BootstrapException
    {
        try {
            $framework->boot();
        } catch (BootstrapException $failure) {
            return $failure;
        }
        self::fail('The bootstrap must fail.');
    }

    private static function assertKernelUnavailable(FrameworkApplication $framework): void
    {
        try {
            $framework->httpKernel();
            self::fail('The HTTP kernel must be unavailable.');
        } catch (InvalidApplicationStateException $failure) {
            self::assertStringContainsString('running', $failure->getMessage());
        }
    }
}

final class EventLog
{
    /** @var list<string> */
    public array $entries = [];
}

final class RequestCounter
{
    public int $value = 0;
}

final class RecordingProvider implements ServiceProvider
{
    /** @param list<string> $dependencies */
    public function __construct(
        private readonly string $id,
        private readonly EventLog $log,
        private readonly array $dependencies = [],
        private readonly ?Throwable $registerFailure = null,
        private readonly ?Throwable $bootFailure = null,
        private readonly ?Throwable $shutdownFailure = null,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return $this->dependencies;
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        $this->record('register', $this->registerFailure);
    }

    public function boot(Application $application): void
    {
        $this->record('boot', $this->bootFailure);
    }

    public function shutdown(Application $application): void
    {
        $this->record('shutdown', $this->shutdownFailure);
    }

    private function record(string $phase, ?Throwable $failure): void
    {
        $this->log->entries[] = $phase . ' ' . $this->id;
        if ($failure !== null) {
            throw $failure;
        }
    }
}

final class SyntheticModule implements Module
{
    /** @param array<string, mixed> $configuration */
    public function __construct(private readonly ModuleMetadata $metadata, private readonly array $configuration = [])
    {
    }

    public function metadata(): ModuleMetadata
    {
        return $this->metadata;
    }

    /** @return array<string, mixed> */
    public function configuration(): array
    {
        return $this->configuration;
    }

    /** @return list<ServiceProvider> */
    public function providers(): array
    {
        return [];
    }
}
