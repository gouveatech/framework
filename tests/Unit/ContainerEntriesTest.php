<?php

declare(strict_types=1);

namespace GouveaTech\Framework\Tests\Unit;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Application\ApplicationState;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Provider\HttpServiceProvider;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

/** P2 regressions: autowired services must see this application, and applications must not share a container. */
final class ContainerEntriesTest extends TestCase
{
    public function test_autowired_services_receive_the_application_configuration_and_container(): void
    {
        $container = new Container();
        $container->bind(NeedsApplicationEntries::class);
        $framework = FrameworkPreset::create(
            configuration: new ConfigRepository(['app' => ['name' => 'synthetic']]),
            container: $container,
        );
        $framework->boot();

        $service = $container->get(NeedsApplicationEntries::class);
        self::assertInstanceOf(NeedsApplicationEntries::class, $service);
        self::assertSame('synthetic', $service->configuration->get('app.name'));
        self::assertSame($framework->core()->configuration(), $service->configuration);
        self::assertSame($container, $service->container);
        self::assertSame($container, $service->psrContainer);
        self::assertSame($framework->core(), $service->application);
        $framework->shutdown();
    }

    public function test_environment_is_not_published_as_a_service(): void
    {
        $framework = FrameworkPreset::create(environment: new Environment(['SYNTHETIC_SECRET' => 'x']));
        $framework->boot();

        try {
            $this->expectException(NotFoundExceptionInterface::class);
            $framework->core()->container()->get(Environment::class);
        } finally {
            $framework->shutdown();
        }
    }

    public function test_host_entries_are_kept_when_they_are_the_same_objects(): void
    {
        $configuration = new ConfigRepository(['app' => ['name' => 'synthetic']]);
        $container = new Container();
        $restricted = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new \LogicException('Synthetic restricted container.');
            }

            public function has(string $id): bool
            {
                return false;
            }
        };
        $container->instance(ConfigRepository::class, $configuration);
        $container->instance(Container::class, $container);
        $container->instance(ContainerInterface::class, $restricted);

        $framework = FrameworkPreset::create(configuration: $configuration, container: $container);
        $framework->boot();

        self::assertSame($configuration, $container->get(ConfigRepository::class));
        self::assertSame($restricted, $container->get(ContainerInterface::class));
        $framework->shutdown();
    }

    public function test_a_different_configuration_in_the_container_is_rejected(): void
    {
        $container = new Container();
        $container->bind(ConfigRepository::class, lifetime: Lifetime::SINGLETON);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(ConfigRepository::class);
        FrameworkPreset::create(configuration: new ConfigRepository(['a' => 1]), container: $container);
    }

    public function test_a_container_cannot_be_shared_by_two_applications(): void
    {
        $container = new Container();
        $first = FrameworkPreset::create(container: $container);

        try {
            FrameworkPreset::create(container: $container);
            self::fail('The second application must be rejected.');
        } catch (InvalidArgumentException $failure) {
            self::assertStringContainsString('another application', $failure->getMessage());
        }

        $first->boot();
        self::assertSame(ApplicationState::RUNNING, $first->state());
        self::assertInstanceOf(ResponseFactory::class, $container->get(ResponseFactory::class));
        $first->shutdown();
    }

    public function test_a_rejected_composition_leaves_the_container_available(): void
    {
        $container = new Container();
        try {
            FrameworkPreset::create(container: $container, providers: [new HttpServiceProvider()]);
            self::fail('A second HTTP provider must be rejected.');
        } catch (\GouveaTech\Core\Exception\DuplicateProviderException) {
            self::assertFalse($container->has(Application::class));
        }

        $framework = FrameworkPreset::create(container: $container);
        $framework->boot();
        self::assertSame(ApplicationState::RUNNING, $framework->state());
        $framework->shutdown();
    }
}

final class NeedsApplicationEntries
{
    public function __construct(
        public readonly ConfigRepository $configuration,
        public readonly Container $container,
        public readonly ContainerInterface $psrContainer,
        public readonly Application $application,
    ) {
    }
}
