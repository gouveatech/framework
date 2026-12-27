<?php

declare(strict_types=1);

namespace GouveaTech\Framework\Tests\Integration;

use GouveaTech\Authentication\Config\AuthenticationConfiguration;
use GouveaTech\Authentication\Contract\AuthenticationContextResolverInterface;
use GouveaTech\Authentication\Contract\AuthenticationRateLimiterInterface;
use GouveaTech\Authentication\Contract\AuthenticationServiceInterface;
use GouveaTech\Authentication\Contract\UserProviderInterface;
use GouveaTech\Authentication\Http\AuthenticationMiddleware;
use GouveaTech\Authentication\Http\WwwAuthenticateResponder;
use GouveaTech\Authentication\Provider\AuthenticationServiceProvider;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Contract\AuthorizationContextResolverInterface;
use GouveaTech\Authorization\Core\AuthorizationServiceProvider;
use GouveaTech\Authorization\Http\AuthenticationAuthorizationRequestResolver;
use GouveaTech\Authorization\Http\AuthorizationMiddleware;
use GouveaTech\Authorization\Http\WwwAuthenticateResponder as AuthorizationChallenge;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Framework\FrameworkApplication;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Multitenant\Tenant;
use GouveaTech\Multitenant\TenantContext;
use GouveaTech\Multitenant\TenantId;
use GouveaTech\Multitenant\TenantScope;
use GouveaTech\Security\Password\PasswordHasher;
use GouveaTech\Session\Config\SessionConfiguration;
use GouveaTech\Session\Contract\SessionManagerInterface;
use GouveaTech\Session\Http\SessionMiddleware;
use GouveaTech\Session\Provider\SessionServiceProvider;
use GouveaTech\Testing\Authentication\InMemoryAuthenticationRateLimiter;
use GouveaTech\Testing\Authentication\InMemoryUserProvider;
use GouveaTech\Testing\Authentication\SyntheticUser;
use GouveaTech\Testing\Authorization\InMemoryAuthorizationData;
use GouveaTech\Testing\Http\TestClient;
use GouveaTech\Testing\Session\InMemorySessionStorage;
use GouveaTech\Testing\Session\InMemorySessionStore;
use GouveaTech\Validator\Validator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * One application with sessions, authentication, authorization, tenants and validation, used only through HTTP.
 * All data is synthetic.
 */
final class HttpApplicationTest extends TestCase
{
    private const PASSWORD = 'synthetic-password-123';

    private InMemorySessionStorage $storage;
    private TenantScope $tenants;
    private FrameworkApplication $framework;

    protected function setUp(): void
    {
        $this->storage = new InMemorySessionStorage();
        $this->tenants = new TenantScope();
        $this->framework = $this->compose();
        $this->framework->boot();
    }

    protected function tearDown(): void
    {
        $this->framework->shutdown();
    }

    public function test_login_opens_a_session_and_reaches_the_protected_route(): void
    {
        $client = $this->client('tenant-a');
        $client->get('/reports')->assertUnauthorized();
        $client->post('/login', ['login' => 'ana', 'password' => 'wrong-password-123'])->assertUnauthorized();
        $client->post('/login', ['login' => 'ana', 'password' => self::PASSWORD])->assertNoContent();

        $client->get('/reports')->assertOk()->assertBodySame('reports of tenant-a')
            ->assertHeaderContains('Cache-Control', 'no-store');
        self::assertFalse($this->storage->hasOpenSessions());
    }

    public function test_authenticated_user_without_permission_is_denied(): void
    {
        $client = $this->client('tenant-a');
        $client->post('/login', ['login' => 'bia', 'password' => self::PASSWORD])->assertNoContent();

        $client->get('/reports')->assertForbidden();
    }

    public function test_a_session_is_not_accepted_by_another_tenant(): void
    {
        $client = $this->client('tenant-a');
        $client->post('/login', ['login' => 'ana', 'password' => self::PASSWORD])->assertNoContent();
        $id = $this->storage->ids()[0];

        $client->get('/reports')->assertOk();

        $this->client('tenant-b')->withCookie('GOUVEATECHSESSID', $id)->get('/reports')->assertUnauthorized();
        // Authentication treats the attempt as a stolen session and ends it everywhere.
        $client->get('/reports')->assertUnauthorized();
        self::assertNull($this->tenants->current());
    }

    public function test_unknown_tenant_never_reaches_the_application(): void
    {
        $this->client('tenant-x')->get('/reports')->assertNotFound()->assertBodySame('Unknown tenant');
    }

    public function test_invalid_input_is_rejected_before_authentication(): void
    {
        $this->client('tenant-a')->post('/login', ['login' => ''])->assertUnprocessable();
        self::assertSame(0, $this->storage->count());
    }

    public function test_missing_adapters_make_authentication_unavailable_instead_of_open(): void
    {
        $framework = $this->compose(withUsers: false);
        $framework->boot();
        $response = (new TestClient($framework->httpKernel(), baseUri: 'https://tenant-a.example.test'))
            ->withCookie('GOUVEATECHSESSID', str_repeat('a', 32))->get('/reports');

        $response->assertStatus(503)->assertDontSee('reports of');
        $framework->shutdown();
    }

    private function client(string $tenant): TestClient
    {
        return new TestClient($this->framework->httpKernel(), baseUri: "https://{$tenant}.example.test");
    }

    private function compose(bool $withUsers = true): FrameworkApplication
    {
        $hash = (new PasswordHasher())->hash(self::PASSWORD);
        $ana = new SyntheticUser('1', 'ana', $hash, 'tenant-a');
        $bia = new SyntheticUser('2', 'bia', $hash, 'tenant-a');
        $tenantA = new TenantReference(TenantId::fromText('tenant-a')->type()->value, 'tenant-a');
        $principal = static fn (SyntheticUser $user): AuthorizationPrincipal => new AuthorizationPrincipal('user', $user->identifier, 'tenant-a', '1');
        $permissions = (new InMemoryAuthorizationData())
            ->addMembership($principal($ana), $tenantA)
            ->addMembership($principal($bia), $tenantA)
            ->grant($principal($ana), 'reports.read', $tenantA);

        $container = new Container();
        if ($withUsers) {
            $container->instance(UserProviderInterface::class, new InMemoryUserProvider($ana, $bia));
        }
        $container->factory(AuthenticationRateLimiterInterface::class, static fn (): AuthenticationRateLimiterInterface => new InMemoryAuthenticationRateLimiter(), Lifetime::SINGLETON);
        $psr17 = new Psr17Factory();
        $sessions = new SessionConfiguration();
        $manager = new AuthorizationManager($permissions, $permissions, AuthorizationTenantMode::STRICT_MULTITENANT, $permissions);
        $tenants = $this->tenants;
        $context = new CurrentTenant($tenants);
        $challenge = new WwwAuthenticateResponder($psr17, $psr17, 'Session');
        $authentication = new AuthenticationMiddleware($container, $psr17, $psr17, $sessions, $context, $challenge);
        $authorization = new AuthorizationMiddleware(
            $manager,
            new AuthenticationAuthorizationRequestResolver($context),
            new PermissionName('reports.read'),
            $psr17,
            $psr17,
            new AuthorizationChallenge($psr17, $psr17, 'Session'),
        );

        return FrameworkPreset::create(
            container: $container,
            providers: [
                new AuthorizationServiceProvider($manager),
                new AuthenticationServiceProvider(new AuthenticationConfiguration(str_repeat('synthetic-test-key-', 2))),
                new SessionServiceProvider($sessions, fn (): InMemorySessionStore => new InMemorySessionStore($this->storage)),
            ],
            configureRoutes: static function (Router $router, Container $container) use ($authentication, $authorization, $context, $tenants): void {
                $responses = $container->get(ResponseFactory::class);
                self::assertInstanceOf(ResponseFactory::class, $responses);
                $router->post('/login', static function (ServerRequestInterface $request) use ($container, $responses, $context): ResponseInterface {
                    $input = Validator::make((array) $request->getParsedBody(), [
                        'login' => 'required|string|max:32',
                        'password' => 'required|string|max:64',
                    ])->validate();
                    if (!$input->passes()) {
                        return $responses->empty(422);
                    }
                    ['login' => $login, 'password' => $password] = $input->validated() + ['login' => null, 'password' => null];
                    $service = $container->get(AuthenticationServiceInterface::class);
                    $session = $request->getAttribute(SessionManagerInterface::REQUEST_ATTRIBUTE);
                    self::assertInstanceOf(AuthenticationServiceInterface::class, $service);
                    self::assertInstanceOf(SessionManagerInterface::class, $session);
                    self::assertIsString($login);
                    self::assertIsString($password);

                    return $responses->empty($service->authenticate($login, $password, $session, $context->resolveContext($request)) === null ? 401 : 204);
                });
                $router->get('/reports', static fn (): ResponseInterface => $responses->text('reports of ' . $tenants->requireCurrent()->tenantId()->value()))
                    ->middleware($authentication, $authorization);
            },
            httpMiddleware: [new TenantMiddleware($tenants, $psr17), new SessionMiddleware($container)],
            psr17Factory: $psr17,
        );
    }
}

/** The tenant comes from the host name and must be registered. */
final class TenantMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly TenantScope $scope, private readonly Psr17Factory $responses)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $name = explode('.', $request->getUri()->getHost())[0];
        if (!in_array($name, ['tenant-a', 'tenant-b'], true)) {
            return $this->responses->createResponse(404)->withBody($this->responses->createStream('Unknown tenant'));
        }

        return $this->scope->run(
            new TenantContext(new Tenant(TenantId::fromText($name))),
            static fn (): ResponseInterface => $handler->handle($request),
        );
    }
}

final class CurrentTenant implements AuthenticationContextResolverInterface, AuthorizationContextResolverInterface
{
    public function __construct(private readonly TenantScope $scope)
    {
    }

    public function resolveContext(ServerRequestInterface $request): string
    {
        return $this->scope->requireCurrent()->tenantId()->value();
    }

    public function resolve(ServerRequestInterface $request, AuthorizationPrincipal $principal): AuthorizationContext
    {
        return new AuthorizationContext(TenantReference::fromMultitenantId($this->scope->requireCurrent()->tenantId()));
    }
}
