<?php

declare(strict_types=1);

/*
 * Installs the committed package in disposable projects, with an empty Composer home and no development
 * dependencies, and answers real HTTP requests with it. The first project receives the zip archive (dist) and the
 * second one the Git repository (source). Every other package comes from Packagist.
 *
 * Only committed files are tested, as in a real installation.
 */

const RUNTIME_PACKAGES = [
    'gouveatech/core', 'gouveatech/framework', 'gouveatech/http',
    'nyholm/psr7', 'nyholm/psr7-server',
    'psr/container', 'psr/http-factory', 'psr/http-message', 'psr/http-server-handler', 'psr/http-server-middleware',
];

const APPLICATION = <<<'PHP'
    <?php

    declare(strict_types=1);

    require dirname(__DIR__) . '/vendor/autoload.php';

    use GouveaTech\Core\Config\ConfigRepository;
    use GouveaTech\Core\Container\Container;
    use GouveaTech\Core\Container\Lifetime;
    use GouveaTech\Framework\FrameworkPreset;
    use GouveaTech\Http\Emitter\SapiResponseEmitter;
    use GouveaTech\Http\Factory\ResponseFactory;
    use GouveaTech\Http\Factory\SapiRequestFactory;
    use GouveaTech\Http\Routing\Router;
    use Psr\Http\Message\ServerRequestInterface;

    final class Counter
    {
        private int $value = 0;

        public function __construct(private readonly ConfigRepository $configuration)
        {
        }

        public function next(): string
        {
            return $this->configuration->string('app.name') . ' ' . $this->value++;
        }
    }

    $framework = FrameworkPreset::create(
        configuration: new ConfigRepository(['app' => ['name' => 'synthetic']]),
        configureRoutes: static function (Router $router, Container $container): void {
            $responses = $container->get(ResponseFactory::class);
            $container->bind(Counter::class, lifetime: Lifetime::SINGLETON);
            $router->get('/health', static fn () => $responses->text($container->get(Counter::class)->next()));
            $router->get('/items/{id}', static fn (ServerRequestInterface $request, array $parameters) => $responses->text(
                'item ' . $parameters['id'] . ' ' . $request->getQueryParams()['name'],
            ));
            $router->get('/failure', static fn () => throw new RuntimeException('synthetic secret'));
        },
    );
    $framework->boot();
    try {
        $container = $framework->core()->container();
        $request = $container->get(SapiRequestFactory::class)->fromGlobals();
        (new SapiResponseEmitter())->emit($framework->httpKernel()->handle($request));
    } finally {
        $framework->shutdown();
    }
    PHP;

$root = dirname(__DIR__);
$work = temporaryDirectory();
$home = ['COMPOSER_HOME' => $work . '/composer-home'];
mkdir($home['COMPOSER_HOME']);

$commit = trim(run(['git', 'rev-parse', 'HEAD'], $root));
run(['git', 'archive', '--format=zip', '--output=' . $work . '/package.zip', 'HEAD'], $root);
$package = array_intersect_key(readJson($root . '/composer.json'), array_flip(['name', 'type', 'license', 'require', 'autoload']));
$package += [
    'version' => 'dev-main',
    'source' => ['type' => 'git', 'url' => $root, 'reference' => $commit],
    'dist' => ['type' => 'zip', 'url' => $work . '/package.zip', 'reference' => $commit],
];

$dist = install($work . '/dist', $package, 'dist', $home);
checkLock($dist, $commit);
checkContents($dist . '/vendor/gouveatech/framework');
checkRequests($dist, $work . '/server.log');

$source = install($work . '/source', $package, 'source', $home);
check(trim(run(['git', 'rev-parse', 'HEAD'], $source . '/vendor/gouveatech/framework')) === $commit, 'source is checked out at ' . $commit);
foreach (['core', 'framework', 'http'] as $name) {
    check(
        treeHash($source . "/vendor/gouveatech/{$name}/src") === treeHash($dist . "/vendor/gouveatech/{$name}/src"),
        "source and dist of gouveatech/{$name} have the same code",
    );
}

fwrite(STDOUT, "Runtime-only consumer check passed.\n");

/**
 * @param array<array-key, mixed> $package
 * @param array<string, string> $environment
 */
function install(string $project, array $package, string $preference, array $environment): string
{
    mkdir($project . '/public', 0777, true);
    file_put_contents($project . '/composer.json', json_encode([
        'name' => 'example/consumer',
        'description' => 'Synthetic runtime-only consumer.',
        'type' => 'project',
        'license' => 'MIT',
        'require' => ['gouveatech/framework' => 'dev-main@dev', 'php' => '>=8.1 <8.6'],
        'repositories' => [['type' => 'package', 'package' => $package]],
        'config' => [
            'allow-plugins' => new stdClass(),
            'preferred-install' => ['gouveatech/*' => $preference, '*' => 'dist'],
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    file_put_contents($project . '/public/index.php', APPLICATION);

    run([...composer(), 'update', '--no-dev', '--classmap-authoritative', '--no-interaction', '--no-progress'], $project, $environment);
    run([...composer(), 'validate', '--strict', '--no-check-all'], $project, $environment);
    run([...composer(), 'check-platform-reqs', '--no-dev'], $project, $environment);
    run([...composer(), 'audit', '--locked'], $project, $environment);
    $again = run([...composer(), 'install', '--no-dev', '--dry-run', '--no-interaction'], $project, $environment);
    check(str_contains($again, 'Nothing to install, update or remove'), "{$preference} installation matches its composer.lock");

    return $project;
}

function checkLock(string $project, string $commit): void
{
    $packages = readJson($project . '/composer.lock')['packages'] ?? [];
    $names = [];
    foreach (is_array($packages) ? $packages : [] as $package) {
        if (!is_array($package) || !is_string($package['name'] ?? null)) {
            fail('composer.lock has an invalid package entry.');
        }
        $names[] = $package['name'];
        $source = is_array($package['source'] ?? null) ? ($package['source']['reference'] ?? null) : null;
        $dist = is_array($package['dist'] ?? null) ? ($package['dist']['reference'] ?? null) : null;
        $version = is_string($package['version'] ?? null) ? $package['version'] : 'dev-unknown';
        $candidate = $package['name'] === 'gouveatech/framework';
        check(
            is_string($source) && $source === $dist && ($candidate ? $source === $commit : !str_starts_with($version, 'dev-')),
            "{$package['name']} {$version}: source = dist = " . (is_string($source) ? $source : 'missing'),
        );
    }
    sort($names);
    check($names === RUNTIME_PACKAGES, 'only the expected runtime packages are installed');
}

function checkContents(string $package): void
{
    foreach (['src', 'composer.json', 'LICENSE', 'README.md', 'CHANGELOG.md', 'SECURITY.md', 'docs'] as $path) {
        check(file_exists($package . '/' . $path), $path . ' is distributed');
    }
    foreach (['.github', 'composer.lock', 'docs/mission', 'phpstan.neon.dist', 'phpunit.xml.dist', 'scripts', 'tests'] as $path) {
        check(!file_exists($package . '/' . $path), $path . ' is not distributed');
    }
    $leaks = [];
    foreach (filesIn($package) as $name => $path) {
        if (preg_match('#(?<![A-Za-z])[A-Za-z]:[\\\\/]{1,2}(?:xampp|Users)|/home/[a-z]|/Users/[a-z]#i', (string) file_get_contents($path)) === 1) {
            $leaks[] = $name;
        }
    }
    check($leaks === [], 'no personal absolute path is distributed ' . implode(', ', $leaks));
}

function checkRequests(string $project, string $log): void
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $name = $probe === false ? '' : (string) stream_socket_get_name($probe, false);
    $port = (int) substr($name, (int) strrpos($name, ':') + 1);
    if ($probe === false || $port === 0) {
        fail('No local port is available.');
    }
    fclose($probe);
    $server = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-S', '127.0.0.1:' . $port, 'index.php'],
        [0 => ['file', nullDevice(), 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $project . '/public',
        null,
        ['bypass_shell' => true],
    );
    if (!is_resource($server)) {
        fail('The PHP server could not start.');
    }
    register_shutdown_function(static function () use ($server): void {
        proc_terminate($server);
        proc_close($server);
    });

    foreach ([
        ['/health', 200, 'synthetic 0'],
        ['/items/42?name=ana', 200, 'item 42 ana'],
        ['/failure', 500, null],
        ['/missing', 404, null],
        // Each request is a new application: the counter of the first one is not seen.
        ['/health', 200, 'synthetic 0'],
    ] as [$path, $expected, $text]) {
        [$status, $body] = request($port, $path);
        check(
            $status === $expected && ($text === null || $body === $text) && !str_contains($body, 'synthetic secret'),
            "GET {$path} answers {$expected}" . ($status === $expected ? '' : " (got {$status}: {$body})"),
        );
    }
}

/** @return array{int, string} */
function request(int $port, string $path): array
{
    $limit = microtime(true) + 20;
    do {
        $body = @file_get_contents('http://127.0.0.1:' . $port . $path, false, stream_context_create([
            'http' => ['ignore_errors' => true, 'timeout' => 20],
        ]));
        if ($body !== false && preg_match('/ (\d{3})( |$)/', $http_response_header[0] ?? '', $match) === 1) {
            return [(int) $match[1], $body];
        }
        usleep(100000);
    } while (microtime(true) < $limit);
    fail('The PHP server did not answer ' . $path);
}

function treeHash(string $directory): string
{
    $hashes = [];
    foreach (filesIn($directory) as $name => $path) {
        // A Windows checkout may convert line endings.
        $hashes[$name] = hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($path)));
    }
    if ($hashes === []) {
        fail($directory . ' is empty.');
    }

    return hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
}

/** @return array<string, string> relative name => path, sorted */
function filesIn(string $directory): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && $file->isFile()) {
            $files[str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1))] = $file->getPathname();
        }
    }
    ksort($files);

    return $files;
}

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fail('FAILED: ' . $message);
    }
    fwrite(STDOUT, 'ok: ' . rtrim($message) . "\n");
}

/**
 * Runs a command without a shell and returns its combined output; any failure stops the check.
 *
 * @param list<string> $command
 * @param array<string, string> $environment
 */
function run(array $command, string $directory, array $environment = []): string
{
    $log = tempnam(sys_get_temp_dir(), 'fwk');
    if ($log === false) {
        fail('A temporary file could not be created.');
    }
    $process = proc_open(
        $command,
        [0 => ['file', nullDevice(), 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $directory,
        $environment + getenv(),
        ['bypass_shell' => true],
    );
    $status = is_resource($process) ? proc_close($process) : -1;
    $output = (string) file_get_contents($log);
    unlink($log);
    if ($status !== 0) {
        fail('Command failed (' . $status . '): ' . implode(' ', $command) . "\n" . $output);
    }

    return $output;
}

function nullDevice(): string
{
    return PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
}

/** @return list<string> the command that runs Composer with this same PHP */
function composer(): array
{
    $candidates = [(string) getenv('COMPOSER_BINARY')];
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
        $candidates[] = $directory . '/composer.phar';
        $candidates[] = $directory . '/composer';
    }
    foreach ($candidates as $candidate) {
        // A shell or .bat wrapper is not a phar and cannot be executed by PHP.
        if ($candidate !== '' && is_file($candidate) && str_contains((string) file_get_contents($candidate, false, null, 0, 4096), 'Phar')) {
            return [PHP_BINARY, $candidate];
        }
    }
    fail('Composer was not found as a phar. Set COMPOSER_BINARY to its path.');
}

/** @return array<array-key, mixed> */
function readJson(string $file): array
{
    $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

    return is_array($data) ? $data : fail($file . ' is not a JSON object.');
}

function temporaryDirectory(): string
{
    $directory = str_replace('\\', '/', (string) realpath(sys_get_temp_dir())) . '/framework-consumer-' . bin2hex(random_bytes(6));
    if (!mkdir($directory, 0700)) {
        fail('A temporary directory could not be created.');
    }
    register_shutdown_function(static function () use ($directory): void {
        // Registered from inside a shutdown function to run last, after the server using the directory has stopped.
        register_shutdown_function(static function () use ($directory): void {
            removeTree($directory);
        });
    });

    return $directory;
}

function removeTree(string $directory): void
{
    foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $item) {
        if (!$item instanceof SplFileInfo) {
            continue;
        }
        $path = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            removeTree($path);
        } elseif (!@unlink($path)) {
            // Git marks its objects read-only on Windows.
            chmod($path, 0666);
            unlink($path);
        }
    }
    rmdir($directory);
}
