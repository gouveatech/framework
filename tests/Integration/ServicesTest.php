<?php

declare(strict_types=1);

namespace GouveaTech\Framework\Tests\Integration;

use GouveaTech\Cache\CachePool;
use GouveaTech\Cache\Codec\SafeValueCodec;
use GouveaTech\Cache\Integration\Core\CacheServiceProvider;
use GouveaTech\Cache\Store\ArrayStore;
use GouveaTech\Console\Application as ConsoleApplication;
use GouveaTech\Console\BufferedOutput;
use GouveaTech\Console\CommandDefinition;
use GouveaTech\Console\CommandInterface;
use GouveaTech\Console\CommandRegistry;
use GouveaTech\Console\Core\ConsoleServiceProvider;
use GouveaTech\Console\InputInterface;
use GouveaTech\Console\OutputInterface;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\Events\Core\EventsServiceProvider;
use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Logging\Core\LoggingServiceProvider;
use GouveaTech\Logging\Handler\InMemoryHandler;
use GouveaTech\Logging\Level;
use GouveaTech\Logging\Logger;
use GouveaTech\Logging\LogManager;
use GouveaTech\Mvc\Controller\ControllerResponder;
use GouveaTech\Mvc\Provider\MvcServiceProvider;
use GouveaTech\Mvc\View\MvcConfiguration;
use GouveaTech\Persistence\Connection\ConnectionRegistry;
use GouveaTech\Persistence\Provider\PersistenceServiceProvider;
use GouveaTech\Persistence\Transaction\TransactionManager;
use GouveaTech\Testing\Http\TestClient;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

/** Database, events, logging, cache and console working together through the preset, with synthetic data. */
final class ServicesTest extends TestCase
{
    private string $database = '';

    protected function setUp(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'fwk');
        self::assertIsString($file);
        $this->database = $file;
    }

    protected function tearDown(): void
    {
        unlink($this->database);
    }

    public function test_request_writes_dispatches_logs_and_rolls_back_on_failure(): void
    {
        $memory = new InMemoryHandler();
        $logs = new LogManager(['app' => new Logger('app', [$memory])], 'app');
        $listeners = new ListenerRegistry();
        $received = [];
        $listeners->addListener(NoteStored::class, static function (NoteStored $event) use (&$received): void {
            $received[] = $event->text;
        });
        $framework = FrameworkPreset::create(
            providers: [
                new PersistenceServiceProvider(['default' => ConnectionConfig::sqlite($this->database)]),
                new EventsServiceProvider($listeners),
                new LoggingServiceProvider($logs),
            ],
            configureRoutes: static function (Router $router, Container $container): void {
                $responses = $container->get(ResponseFactory::class);
                self::assertInstanceOf(ResponseFactory::class, $responses);
                $router->post('/notes/{text}', static function ($request, array $parameters) use ($container, $responses): ResponseInterface {
                    $text = $parameters['text'] ?? null;
                    self::assertIsString($text);
                    $transactions = $container->get(TransactionManager::class);
                    $events = $container->get(EventDispatcherInterface::class);
                    self::assertInstanceOf(TransactionManager::class, $transactions);
                    self::assertInstanceOf(EventDispatcherInterface::class, $events);
                    $transactions->transaction(static function () use ($transactions, $events, $text): void {
                        $transactions->connection()->executeStatement('INSERT INTO notes (text) VALUES (:text)', ['text' => $text]);
                        if ($text === 'broken') {
                            throw new RuntimeException('synthetic storage failure');
                        }
                        $transactions->afterCommit(static fn () => $events->dispatch(new NoteStored($text)));
                    });

                    return $responses->empty(201);
                });
            },
            reporter: static function (Throwable $failure) use ($logs): void {
                $logs->error('Request failed.', ['exception' => $failure]);
            },
        );
        $framework->boot();
        $query = static fn (string $sql): mixed => $framework->core()->run(WorkUnitType::CLI_COMMAND, static function () use ($framework, $sql): mixed {
            $registry = $framework->core()->container()->get(ConnectionRegistry::class);
            self::assertInstanceOf(ConnectionRegistry::class, $registry);

            return str_starts_with($sql, 'SELECT') ? $registry->connection()->scalar($sql) : $registry->connection()->executeStatement($sql);
        });
        $query('CREATE TABLE notes (text TEXT NOT NULL)');

        $client = new TestClient($framework->httpKernel());
        $client->post('/notes/first')->assertCreated();
        $client->post('/notes/broken')->assertStatus(500)->assertDontSee('synthetic');
        $client->post('/notes/second')->assertCreated();

        self::assertSame(2, (int) (is_numeric($count = $query('SELECT COUNT(*) FROM notes')) ? $count : -1));
        self::assertSame(['first', 'second'], $received);
        self::assertTrue($memory->hasRecord(Level::Error, 'Request failed.'));
        self::assertCount(1, $memory->records());
        $framework->shutdown();
    }

    public function test_console_command_uses_the_same_configuration_and_cache(): void
    {
        $commands = (new CommandRegistry())->registerService(new CommandDefinition('app:name', 'Shows the name.'), ShowName::class);
        $container = new Container();
        $container->bind(ShowName::class);
        $framework = FrameworkPreset::create(
            configuration: new ConfigRepository(['app' => ['name' => 'synthetic']]),
            container: $container,
            providers: [
                new ConsoleServiceProvider($commands, '1.0.0'),
                new CacheServiceProvider(static fn (): CachePool => new CachePool(new ArrayStore(), new SafeValueCodec())),
            ],
        );
        $framework->boot();
        $output = new BufferedOutput();

        $status = $framework->core()->run(WorkUnitType::CLI_COMMAND, static function () use ($container, $output): int {
            $console = $container->get(ConsoleApplication::class);
            self::assertInstanceOf(ConsoleApplication::class, $console);

            return $console->run(['app', 'app:name'], $output);
        });

        self::assertSame(0, $status);
        self::assertStringContainsString('synthetic', json_encode($output->messages(), JSON_THROW_ON_ERROR));
        $framework->shutdown();
    }

    public function test_autowired_controller_renders_an_escaped_view(): void
    {
        $framework = FrameworkPreset::create(
            configuration: new ConfigRepository(['app' => ['name' => '<b>synthetic</b>']]),
            providers: [new MvcServiceProvider(new MvcConfiguration([dirname(__DIR__) . '/fixtures/views']))],
            configureRoutes: static function (Router $router, Container $container): void {
                $container->bind(GreetingController::class);
                $router->get('/greeting', new ControllerAction(GreetingController::class, 'show'));
            },
        );
        $framework->boot();

        (new TestClient($framework->httpKernel()))->get('/greeting')->assertOk()
            ->assertBodySame("<h1>&lt;b&gt;synthetic&lt;/b&gt;</h1>\n");
        $framework->shutdown();
    }
}

final class GreetingController
{
    public function __construct(private readonly ConfigRepository $configuration, private readonly ControllerResponder $responses)
    {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->responses->view('greeting', ['title' => $this->configuration->string('app.name')]);
    }
}

final class NoteStored
{
    public function __construct(public readonly string $text)
    {
    }
}

/** Autowired: receives the configuration of the application that runs it. */
final class ShowName implements CommandInterface
{
    public function __construct(private readonly ConfigRepository $configuration, private readonly CachePool $cache)
    {
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->cache->save($this->cache->getItem('name')->set($this->configuration->string('app.name')));
        $name = $this->cache->getItem('name')->get();
        $output->writeLine(is_string($name) ? $name : 'missing');

        return 0;
    }
}
