<?php

declare(strict_types=1);

namespace GouveaTech\Framework;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Application\ApplicationState;
use GouveaTech\Core\Exception\InvalidApplicationStateException;
use GouveaTech\Http\Kernel\HttpKernel;
use GouveaTech\Http\Provider\HttpServiceProvider;

/** A small handle for the Core application and the HTTP kernel installed by the preset. */
final class FrameworkApplication
{
    /** @internal Use FrameworkPreset::create(), which keeps the application and its HTTP provider together. */
    public function __construct(
        private readonly Application $core,
        private readonly HttpServiceProvider $httpProvider,
    ) {
    }

    public function core(): Application
    {
        return $this->core;
    }

    public function state(): ApplicationState
    {
        return $this->core->state();
    }

    /** Provider registration is complete; Core bootstrap remains an explicit consumer action. */
    public function boot(): void
    {
        $this->core->boot();
    }

    /**
     * Available only while the application is running.
     *
     * @throws InvalidApplicationStateException
     */
    public function httpKernel(): HttpKernel
    {
        if ($this->core->state() !== ApplicationState::RUNNING) {
            throw new InvalidApplicationStateException('The HTTP kernel is available only while the application is running.');
        }

        return $this->httpProvider->kernel();
    }

    /**
     * Does nothing when already stopped. After a failed boot Core has already released everything, so this throws
     * InvalidApplicationStateException: keep boot() outside the try/finally that calls shutdown().
     */
    public function shutdown(): void
    {
        $this->core->shutdown();
    }
}
