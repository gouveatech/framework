<?php

declare(strict_types=1);

namespace GouveaTech\Framework\Tests\Integration;

use GouveaTech\Authentication\Config\AuthenticationConfiguration;
use GouveaTech\Authentication\Contract\AuthenticationServiceInterface;
use GouveaTech\Authentication\Provider\AuthenticationServiceProvider;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Contract\PermissionAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\RoleAssignmentProviderInterface;
use GouveaTech\Authorization\Core\AuthorizationServiceProvider;
use GouveaTech\Authorization\Decision\AuthorizationOutcome;
use GouveaTech\Authorization\Decision\AuthorizationVote;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\Authorization\Role\RoleName;
use GouveaTech\Cache\CachePool;
use GouveaTech\Cache\Codec\SafeValueCodec;
use GouveaTech\Cache\Integration\Core\CacheServiceProvider;
use GouveaTech\Cache\Store\ArrayStore;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\Core\ConsoleServiceProvider;
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Core\Module\Module;
use GouveaTech\Core\Module\ModuleMetadata;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\Events\Core\EventsServiceProvider;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Logging\Core\LoggingServiceProvider;
use GouveaTech\Logging\LogManager;
use GouveaTech\Logging\Logger;
use GouveaTech\Mvc\Provider\MvcServiceProvider;
use GouveaTech\Mvc\View\MvcConfiguration;
use GouveaTech\Mvc\View\ViewRendererInterface;
use GouveaTech\Multitenant\Tenant;
use GouveaTech\Multitenant\TenantContext;
use GouveaTech\Multitenant\TenantId;
use GouveaTech\Multitenant\TenantScope;
use GouveaTech\Persistence\Connection\ConnectionRegistry;
use GouveaTech\Persistence\Provider\PersistenceServiceProvider;
use GouveaTech\Session\Config\SessionConfiguration;
use GouveaTech\Session\Provider\SessionServiceProvider;
use GouveaTech\Validator\Validator;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;

final class PublicCompositionTest extends TestCase
{
    public function test_public_mvc_provider_composes_with_http_and_renders_a_view(): void
    {
        $configuration = new MvcConfiguration([__DIR__ . '/../fixtures/views']);
        $framework = FrameworkPreset::create(
            providers: [new MvcServiceProvider($configuration)],
            configureRoutes: static function (Router $router, Container $container, ConfigRepository $settings): void {
                $responses = $container->get(ResponseFactory::class);
                if (!$responses instanceof ResponseFactory) {
                    throw new \RuntimeException('The public HTTP provider was not registered.');
                }
                $router->get('/profile', static function () use ($container, $responses): \Psr\Http\Message\ResponseInterface {
                    $renderer = $container->get(ViewRendererInterface::class);
                    if (!$renderer instanceof ViewRendererInterface) {
                        throw new \RuntimeException('The public MVC provider was not registered.');
                    }
                    return $responses->html($renderer->render('profile'));
                });
            },
        );
        $framework->boot();

        try {
            $requestFactory = $framework->core()->container()->get(ServerRequestFactoryInterface::class);
            self::assertInstanceOf(ServerRequestFactoryInterface::class, $requestFactory);
            $response = $framework->httpKernel()->handle($requestFactory->createServerRequest('GET', 'https://example.test/profile'));
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('<p>mvc-view-ready</p>', (string) $response->getBody());
        } finally {
            $framework->shutdown();
        }
    }

    public function test_public_console_events_and_module_configuration_are_explicit(): void
    {
        $framework = FrameworkPreset::create(
            modules: [new EventsModuleFixture()],
            providers: [
                new ConsoleServiceProvider(new CommandRegistry(), '0.1.0'),
                new ConsoleDependentProvider(),
            ],
        );
        $framework->boot();

        try {
            $container = $framework->core()->container();
            self::assertTrue($container->has(CommandRegistry::class));
            self::assertTrue($container->has(EventDispatcherInterface::class));
            self::assertTrue($container->has(ProviderOrderMarker::class));
            self::assertSame('enabled', $framework->core()->configuration()->get('tests.events'));
        } finally {
            $framework->shutdown();
        }
    }

    public function test_public_session_authentication_and_authorization_providers_keep_denial_closed(): void
    {
        $manager = new AuthorizationManager(
            new EmptyAssignments(),
            new EmptyAssignments(),
            AuthorizationTenantMode::SINGLE_TENANT,
        );
        $framework = FrameworkPreset::create(providers: [
            new AuthorizationServiceProvider($manager),
            new AuthenticationServiceProvider(new AuthenticationConfiguration(str_repeat('synthetic-test-key-', 2))),
            new SessionServiceProvider(),
        ]);
        $framework->boot();

        try {
            $container = $framework->core()->container();
            self::assertTrue($container->has(SessionConfiguration::class));
            self::assertTrue($container->has(AuthenticationConfiguration::class));
            self::assertTrue($container->has(AuthenticationServiceInterface::class));
            self::assertSame($manager, $container->get(AuthorizationManagerInterface::class));

            $decision = $manager->decide(new AuthorizationRequest(
                new AuthorizationPrincipal('user', 'synthetic-user', 'web', 'v1'),
                new PermissionName('reports.read'),
                new AuthorizationContext(),
            ));
            self::assertSame(AuthorizationOutcome::DENIED, $decision->outcome);
        } finally {
            $framework->shutdown();
        }
    }

    public function test_public_cache_and_logging_providers_resolve_inside_core_work_scope(): void
    {
        $manager = new LogManager(['app' => new Logger('app')], 'app');
        $framework = FrameworkPreset::create(providers: [
            new LoggingServiceProvider($manager),
            new CacheServiceProvider(static fn (Container $container): CachePool => new CachePool(new ArrayStore(), new SafeValueCodec())),
        ]);
        $framework->boot();

        try {
            $framework->core()->run(WorkUnitType::CLI_COMMAND, static function () use ($framework): void {
                $container = $framework->core()->container();
                $pool = $container->get(CachePool::class);
                self::assertInstanceOf(CachePool::class, $pool);
                $item = $pool->getItem('framework.health');
                $item->set('ok');
                self::assertTrue($pool->save($item));
                self::assertSame('ok', $pool->getItem('framework.health')->get());
                self::assertTrue($container->has(LogManager::class));
            });
        } finally {
            $framework->shutdown();
        }
    }

    public function test_datalayer_persistence_provider_uses_sqlite_in_one_core_scope(): void
    {
        $framework = FrameworkPreset::create(providers: [
            new PersistenceServiceProvider(['default' => ConnectionConfig::sqlite()]),
        ]);
        $framework->boot();

        try {
            $driver = $framework->core()->run(WorkUnitType::CLI_COMMAND, static function () use ($framework): string {
                $registry = $framework->core()->container()->get(ConnectionRegistry::class);
                self::assertInstanceOf(ConnectionRegistry::class, $registry);
                return $registry->connection()->driver();
            });
            self::assertSame('sqlite', $driver);
        } finally {
            $framework->shutdown();
        }
    }

    public function test_multitenant_context_can_be_injected_as_scoped_application_service(): void
    {
        $container = new Container();
        $container->factory(TenantScope::class, static fn (): TenantScope => new TenantScope(), Lifetime::SCOPED);
        $framework = FrameworkPreset::create(container: $container);
        $framework->boot();

        try {
            $tenant = new TenantContext(new Tenant(TenantId::fromText('synthetic-a')));
            $firstScope = $framework->core()->run(WorkUnitType::HTTP_REQUEST, static function () use ($framework, $tenant): TenantScope {
                $scope = $framework->core()->container()->get(TenantScope::class);
                self::assertInstanceOf(TenantScope::class, $scope);
                self::assertNull($scope->current());
                self::assertSame('synthetic-a', $scope->run($tenant, static fn (TenantContext $active): string => $active->tenantId()->value()));
                self::assertNull($scope->current());
                return $scope;
            });
            $secondScopeResult = $framework->core()->run(WorkUnitType::HTTP_REQUEST, static function () use ($framework): TenantScope {
                $scope = $framework->core()->container()->get(TenantScope::class);
                if (!$scope instanceof TenantScope) {
                    throw new \RuntimeException('The optional tenant scope service is unavailable.');
                }
                return $scope;
            });
            if (!$secondScopeResult instanceof TenantScope) {
                throw new \RuntimeException('The optional tenant scope service returned an invalid value.');
            }
            $secondScope = $secondScopeResult;
            self::assertNotSame($firstScope, $secondScope);
            self::assertNull($secondScope->current());
        } finally {
            $framework->shutdown();
        }
    }

    public function test_validator_is_available_as_an_explicit_optional_package(): void
    {
        $result = Validator::make(
            ['name' => 'Synthetic'],
            ['name' => 'required|string|max:32'],
        )->validate();

        self::assertTrue($result->passes());
        self::assertSame(['name' => 'Synthetic'], $result->validated());
    }
}

final class EventsModuleFixture implements Module
{
    public function metadata(): ModuleMetadata
    {
        return new ModuleMetadata('tests.events', '0.1.0');
    }

    public function configuration(): array
    {
        return ['tests' => ['events' => 'enabled']];
    }

    public function providers(): array
    {
        return [new EventsServiceProvider()];
    }
}

final class ConsoleDependentProvider implements ServiceProvider
{
    public function id(): string
    {
        return 'tests.console-dependent';
    }

    public function dependencies(): array
    {
        return ['gouveatech.console'];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        if (!$container->has(CommandRegistry::class)) {
            throw new \RuntimeException('Console provider ordering was not respected.');
        }
        $container->instance(ProviderOrderMarker::class, new ProviderOrderMarker());
    }

    public function boot(Application $application): void
    {
    }

    public function shutdown(Application $application): void
    {
    }
}

final class ProviderOrderMarker
{
}

final class EmptyAssignments implements RoleAssignmentProviderInterface, PermissionAssignmentProviderInterface
{
    /** @return iterable<RoleName> */
    public function rolesFor(AuthorizationPrincipal $principal, AuthorizationContext $context): iterable
    {
        return [];
    }

    /** @return iterable<AuthorizationVote> */
    public function directVotesFor(AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return [];
    }

    /** @return iterable<AuthorizationVote> */
    public function roleVotesFor(RoleName $role, AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return [];
    }
}
