<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use Psr\Http\Message\ServerRequestFactoryInterface;

$framework = FrameworkPreset::create(
    configuration: new ConfigRepository(['app' => ['name' => 'synthetic-demo']]),
    configureRoutes: static function (Router $router, Container $container, ConfigRepository $configuration): void {
        $responses = $container->get(ResponseFactory::class);
        if (!$responses instanceof ResponseFactory) {
            throw new RuntimeException('The HTTP response service is unavailable.');
        }
        $router->get('/health', static fn () => $responses->json([
            'application' => $configuration->string('app.name'),
            'status' => 'ok',
        ]));
    },
);

$framework->boot();
try {
    $requestFactory = $framework->core()->container()->get(ServerRequestFactoryInterface::class);
    if (!$requestFactory instanceof ServerRequestFactoryInterface) {
        throw new RuntimeException('The PSR-17 request factory is unavailable.');
    }
    $request = $requestFactory->createServerRequest('GET', 'https://example.test/health');
    $response = $framework->httpKernel()->handle($request);
    if ($response->getStatusCode() !== 200) {
        throw new RuntimeException('The synthetic HTTP request did not succeed.');
    }

    echo (string) $response->getBody() . PHP_EOL;
} finally {
    $framework->shutdown();
}
