<?php

declare(strict_types=1);

$repositoryRoot = dirname(__DIR__);
$temporaryRoot = sys_get_temp_dir();
$consumerName = 'gouveatech-framework-consumer-' . bin2hex(random_bytes(8));
$consumerDirectory = $temporaryRoot . DIRECTORY_SEPARATOR . $consumerName;
$marker = 'GT-FRAMEWORK-090:' . bin2hex(random_bytes(16));

if (!mkdir($consumerDirectory, 0700)) {
    throw new RuntimeException('Could not create the isolated consumer directory.');
}
if (file_put_contents($consumerDirectory . DIRECTORY_SEPARATOR . '.framework-candidate-owner', $marker, LOCK_EX) === false) {
    rmdir($consumerDirectory);
    throw new RuntimeException('Could not mark the isolated consumer directory.');
}

/** @param list<string> $arguments */
$runComposer = static function (array $arguments, string $workingDirectory): void {
    $command = 'composer ' . implode(' ', array_map('escapeshellarg', $arguments));
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR],
        $pipes,
        $workingDirectory,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start Composer for the isolated consumer.');
    }
    fclose($pipes[0]);
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException(
            'Isolated consumer Composer command failed: composer ' . implode(' ', $arguments) . ' (exit code ' . $status . ').',
        );
    }
};

/** @return array<string, mixed> */
$createConsumerManifest = static function (string $candidatePath): array {
    return [
        'name' => 'gouveatech/framework-consumer-candidate',
        'description' => 'Synthetic runtime-only consumer for the local Framework P1 candidate.',
        'type' => 'project',
        'license' => 'MIT',
        'authors' => [['name' => 'Angelo Gouvea']],
        'require' => [
            'gouveatech/framework' => 'dev-main@dev',
            'php' => '>=8.1 <8.6',
        ],
        'repositories' => [[
            'type' => 'path',
            'url' => $candidatePath,
            'options' => ['symlink' => false],
        ]],
        'config' => [
            'allow-plugins' => new stdClass(),
            'platform-check' => true,
            'sort-packages' => true,
        ],
        'minimum-stability' => 'stable',
        'prefer-stable' => true,
    ];
};

$removeOwnedConsumer = static function (string $directory, string $expectedMarker, string $temporaryDirectory): void {
    if (dirname($directory) !== $temporaryDirectory
        || !str_starts_with(basename($directory), 'gouveatech-framework-consumer-')
        || is_link($directory)
    ) {
        throw new RuntimeException('Refusing to remove a path outside the isolated consumer.');
    }

    $ownerFile = $directory . DIRECTORY_SEPARATOR . '.framework-candidate-owner';
    if (!is_file($ownerFile) || file_get_contents($ownerFile) !== $expectedMarker) {
        throw new RuntimeException('Refusing to remove a consumer whose ownership marker changed.');
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $entry) {
        $path = $entry->getPathname();
        if ($entry->isLink() || $entry->isFile()) {
            if (!unlink($path)) {
                throw new RuntimeException('Could not remove an isolated consumer file.');
            }
        } elseif ($entry->isDir() && !rmdir($path)) {
            throw new RuntimeException('Could not remove an isolated consumer directory.');
        }
    }
    if (!rmdir($directory)) {
        throw new RuntimeException('Could not remove the isolated consumer root.');
    }
};

try {
    $manifest = $createConsumerManifest($repositoryRoot);
    $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    if (file_put_contents($consumerDirectory . DIRECTORY_SEPARATOR . 'composer.json', $manifestJson, LOCK_EX) === false) {
        throw new RuntimeException('Could not write the isolated consumer manifest.');
    }

    echo "Consumer: local Framework candidate only; external dependencies must resolve from stable Packagist packages.\n";
    $runComposer(['update', '--no-dev', '--no-interaction', '--prefer-dist', '--no-progress'], $consumerDirectory);
    $runComposer(['validate', '--strict'], $consumerDirectory);
    $runComposer(['audit', '--locked'], $consumerDirectory);
    $runComposer(['check-platform-reqs', '--no-dev'], $consumerDirectory);
    $runComposer(['dump-autoload', '--no-dev', '--classmap-authoritative', '--no-interaction'], $consumerDirectory);

    $lockPath = $consumerDirectory . DIRECTORY_SEPARATOR . 'composer.lock';
    $lockDocument = json_decode((string) file_get_contents($lockPath), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($lockDocument) || !is_array($lockDocument['packages'] ?? null)) {
        throw new RuntimeException('The isolated consumer lock file is invalid.');
    }
    foreach (['gouveatech/core', 'gouveatech/http'] as $runtimePackage) {
        $lockedPackage = null;
        foreach ($lockDocument['packages'] as $candidatePackage) {
            if (is_array($candidatePackage) && ($candidatePackage['name'] ?? null) === $runtimePackage) {
                $lockedPackage = $candidatePackage;
                break;
            }
        }
        $sourceReference = is_array($lockedPackage) ? ($lockedPackage['source']['reference'] ?? null) : null;
        $distReference = is_array($lockedPackage) ? ($lockedPackage['dist']['reference'] ?? null) : null;
        if (!is_string($sourceReference) || $sourceReference === '' || $sourceReference !== $distReference) {
            throw new RuntimeException('A public runtime package has missing or mismatched source/dist references.');
        }
        echo $runtimePackage . ' source=dist ' . $sourceReference . PHP_EOL;
    }

    $consumerScript = <<<'PHP'
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Composer\InstalledVersions;
use GouveaTech\Core\Container\Container;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use Psr\Http\Message\ServerRequestFactoryInterface;

if (!class_exists(FrameworkPreset::class)) {
    throw new RuntimeException('The candidate Framework class is absent from autoload.');
}
$classmap = require __DIR__ . '/vendor/composer/autoload_classmap.php';
if (!is_array($classmap) || !isset($classmap[FrameworkPreset::class])) {
    throw new RuntimeException('The authoritative classmap does not contain FrameworkPreset.');
}
foreach ([
    'gouveatech/assets',
    'gouveatech/authentication',
    'gouveatech/authorization',
    'gouveatech/cache',
    'gouveatech/console',
    'gouveatech/datalayer',
    'gouveatech/events',
    'gouveatech/logging',
    'gouveatech/multitenant',
    'gouveatech/mvc',
    'gouveatech/persistence',
    'gouveatech/security',
    'gouveatech/session',
    'gouveatech/testing',
    'gouveatech/ui',
    'gouveatech/validator',
    'phpstan/phpstan',
    'phpunit/phpunit',
] as $developmentPackage) {
    if (InstalledVersions::isInstalled($developmentPackage)) {
        throw new RuntimeException('A development-only package leaked into the runtime consumer.');
    }
}

$framework = FrameworkPreset::create(
    configureRoutes: static function (Router $router, Container $container, \GouveaTech\Core\Config\ConfigRepository $configuration): void {
        $responses = $container->get(ResponseFactory::class);
        if (!$responses instanceof ResponseFactory) {
            throw new RuntimeException('The public HTTP response factory is unavailable.');
        }
        $router->get('/health', static fn () => $responses->text('framework-runtime-ok'));
    },
);
$framework->boot();
try {
    $factory = $framework->core()->container()->get(ServerRequestFactoryInterface::class);
    if (!$factory instanceof ServerRequestFactoryInterface) {
        throw new RuntimeException('The PSR-17 request factory is unavailable.');
    }
    $response = $framework->httpKernel()->handle($factory->createServerRequest('GET', 'https://example.test/health'));
    if ($response->getStatusCode() !== 200 || (string) $response->getBody() !== 'framework-runtime-ok') {
        throw new RuntimeException('The isolated runtime request did not return the expected response.');
    }
} finally {
    $framework->shutdown();
}

foreach (['gouveatech/core', 'gouveatech/http'] as $package) {
    $version = InstalledVersions::getPrettyVersion($package);
    if ($version === null || str_starts_with($version, 'dev-')) {
        throw new RuntimeException('A runtime dependency did not resolve to a stable public version.');
    }
    echo $package . ': ' . $version . PHP_EOL;
}
echo "Runtime-only authoritative autoload and HTTP consumer passed.\n";
PHP;

    if (file_put_contents($consumerDirectory . DIRECTORY_SEPARATOR . 'consumer.php', $consumerScript, LOCK_EX) === false) {
        throw new RuntimeException('Could not write the isolated consumer probe.');
    }
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($consumerDirectory . DIRECTORY_SEPARATOR . 'consumer.php'), $consumerStatus);
    if ($consumerStatus !== 0) {
        throw new RuntimeException('The isolated runtime consumer failed.');
    }
} finally {
    $removeOwnedConsumer($consumerDirectory, $marker, $temporaryRoot);
}
