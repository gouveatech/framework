<?php

declare(strict_types=1);

namespace GouveaTech\Framework;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Application\ApplicationState;
use GouveaTech\Http\Kernel\HttpKernel;
use GouveaTech\Http\Provider\HttpServiceProvider;

/** A small handle for the Core application and the HTTP kernel installed by the preset. */
final class FrameworkApplication
{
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

    /** Available only after a successful explicit bootstrap. */
    public function httpKernel(): HttpKernel
    {
        return $this->httpProvider->kernel();
    }

    public function shutdown(): void
    {
        $this->core->shutdown();
    }
}
