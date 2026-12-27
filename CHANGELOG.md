# Changelog

All notable changes to `gouveatech/framework` are documented in this file.

## Unreleased

- Add the Core + HTTP `FrameworkPreset` and explicit application handle.
- Add optional module/provider composition without loading optional packages implicitly.
- Add integration tests, runtime consumer checks, documentation and PHP 8.1–8.5 Ubuntu/Windows CI.
- Register `Application`, `ConfigRepository`, `Container` and PSR-11 `ContainerInterface` in the application's container.
  Services that asked for them in a constructor used to receive a new, empty configuration or container.
- Reject a container that already belongs to another application, or that holds a different `ConfigRepository` or
  `Container`. A failed boot of the second application used to close the container of the first one.
- `FrameworkApplication::httpKernel()` now throws Core's `InvalidApplicationStateException` (a `RuntimeException`) unless
  the application is running. The constructor is internal.
- Declare `psr/container` and `psr/http-server-middleware`, which the code uses directly.
