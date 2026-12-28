# Changelog

All notable changes to `gouveatech/framework` are documented in this file.

## 0.2.0 — 2026-12-28

- The license is now source-available under MIT + Commons Clause 1.0 + GouveaTech Commercial Integration and
  Attribution Addendum 1.0. Earlier releases (`v0.1.0`) remain under their original MIT terms.
- Composer requirements now accept the source-available releases of: `gouveatech/core` ^0.1.0 || ^0.2.1, `gouveatech/http` ^0.1.0 || ^0.2.3.
- PHP code, APIs and behavior are unchanged.

## 0.1.0 — 2026-12-27

First release.

- `FrameworkPreset::create()` joins Core and HTTP with the modules, providers, routes and middleware given by the
  application. Optional packages are never loaded implicitly.
- `FrameworkApplication` handles `boot()`, `httpKernel()`, `state()`, `shutdown()` and access to Core. `httpKernel()`
  throws Core's `InvalidApplicationStateException` unless the application is running.
- `Application`, `ConfigRepository`, `Container` and PSR-11 `ContainerInterface` are registered in the application's
  container, so services can ask for them in their constructors.
- A container that belongs to another application, or holds a different `ConfigRepository` or `Container`, is rejected.
- Runtime dependencies are Core, HTTP, `psr/container` and `psr/http-server-middleware`.
