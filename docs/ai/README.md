# Agent guide

## Package identity

- Composer: `gouveatech/framework`
- Namespace: `GouveaTech\Framework\`
- Runtime: PHP `>=8.1 <8.6`; source-available ([LICENSE](../../LICENSE))
- Install with `composer require gouveatech/framework`. Version 0.1.0 is the first release.

## Composition

Use `FrameworkPreset::create()` to build a fresh `FrameworkApplication`. The preset includes Core and HTTP only.
Call `boot()` explicitly, obtain the HTTP kernel with `httpKernel()`, and call `shutdown()` after all Core work scopes
finish. `core()` exposes the underlying Core application when its public configuration, module, provider, container or
scope APIs are needed. Never share a container between applications, and keep `boot()` outside the `try`/`finally` that
calls `shutdown()`.

Pass optional `Module` and `ServiceProvider` objects. Framework never discovers classes or activates optional
packages by package name. The default environment is empty and no superglobal is read by preset construction.

## Boundaries

- Do not claim Framework supplies authentication, authorization, CSRF, persistence or tenant isolation.
- Do not introduce aliases, path repositories, local dependencies or `dev-main` into package runtime metadata.
- Keep provider/module configuration explicit and fail closed on invalid composition.
- Use synthetic values in tests. Do not add credentials, production data or client records.
- Preserve Core/HTTP PSR and `ExecutionScope` behavior; do not create alternate containers or global registries.

## Checks

Run `composer check`. The CI matrix covers PHP 8.1–8.5 on Ubuntu and Windows, with separate runtime-consumer and
Code Audit/git metadata jobs. `composer consumer` tests the last commit, not uncommitted changes. Record any locally unavailable platform as not executed until CI provides a run tied to
the tested SHA.
