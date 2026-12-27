# Architecture

## Purpose

Framework is a small distribution and composition layer. It does not replace implementations from Core, HTTP, MVC,
or other libraries. It provides `FrameworkPreset` and `FrameworkApplication` around the public Core and HTTP contracts.

## Dependency and compatibility matrix

| Package/component | P1 classification | Constraint/version evidence | Reason |
|---|---|---|---|
| `gouveatech/core` | Essential runtime | `^0.1.0` | Application, PSR-11 container, `Module`, `ServiceProvider`, configuration and `ExecutionScope`. |
| `gouveatech/http` | Essential runtime | `^0.1.0` | PSR-7/15 request pipeline, router, response factory and HTTP provider. It already requires Core. |
| `psr/container` | Transitively resolved | Core `^2.0` | Framework does not use a different container or version constraint. |
| PSR HTTP interfaces and Nyholm PSR-7 | Transitively resolved | HTTP package constraints | HTTP contracts and default PSR-17 implementation. |
| `gouveatech/mvc` | Optional integration | `^0.1.0` | Explicit MVC provider depends on the HTTP provider; not needed for a JSON/text HTTP app. |
| `gouveatech/console` | Optional development/runtime integration | `^0.1.1` | CLI commands are not needed for HTTP-only apps. |
| `gouveatech/datalayer` + `gouveatech/persistence` | Optional infrastructure | `^0.2.0` + `^0.2.0` | Database access and scoped connection/transaction providers; no database is imposed by Framework. |
| `gouveatech/session` + `gouveatech/authentication` + `gouveatech/authorization` | Optional security/application modules | `^0.1.1` + `^0.1.1` + `^0.1.0` | Must be installed and configured by applications that need these contracts; no identity or permission is granted implicitly. |
| `gouveatech/security` | Optional security primitives | `^0.1.1` | Transitive for session/authentication in those compositions; direct use is application-specific. |
| `gouveatech/events`, `logging`, `cache` | Optional services | `^0.1.0` each | Each has an explicit Core provider and can be added when required. |
| `gouveatech/multitenant`, `validator` | Optional libraries without an automatic Framework provider | `^0.1.0` each | Pure contracts/operations remain application-owned; pass an explicit adapter/provider when one exists. |
| `gouveatech/router` | Specialized standalone router; not required by this preset | `^1.0.0` in the public I2 package set | HTTP already provides the router used by the Framework bootstrap; a separate router package is not silently substituted. |
| `gouveatech/assets`, `ui`, `testing` | Optional specialized integrations | `^0.1.0`, `^0.1.1`, `^0.1.0` | Not required to serve or route HTTP requests. |
| Product packages (Admin, DataGrid, Charts, Media, Queues, etc.) | Specialized products | Installed by the application | Outside the minimum bootstrap and not part of this runtime dependency set. |
| PHPUnit, PHPStan and integration packages | Development only | See root `composer.json` and `composer.lock` | Exercise public contracts and the stable package matrix; not installed by runtime consumers. |

Stable versions in this matrix were checked against the Packagist package pages and the public-package lock used by
the Onda 2 integration consumer. The Framework package itself has no `version`, `repositories`, `replace`, `provide`
or branch alias entry. Composer resolves its runtime constraints through normal SemVer.

## Bootstrap flow

1. Consumer supplies configuration, an optional Core container/environment, module objects, provider objects, and
   route/middleware declarations.
2. `FrameworkPreset::create()` validates that modules, providers and middleware are lists containing the required
   interface instances. Defaults are fresh `ConfigRepository`, `Container`, and empty `Environment` objects.
3. It creates one Core `Application`, registers modules, then the HTTP provider, then explicit application providers.
4. It returns a `FrameworkApplication` before any provider has registered or booted.
5. Consumer calls `boot()`. Core validates module metadata and dependency graphs, merges module configuration,
   deterministically orders providers, registers all services, freezes configuration/container and boots providers.
6. `httpKernel()` exposes the HTTP kernel only after the HTTP provider has booted. Each `handle()` call enters a Core
   `HTTP_REQUEST` execution scope.
7. Consumer shuts down after all work scopes finish. Core calls provider shutdown in reverse order and closes its
   container.

## Public API

- `FrameworkPreset::create(...)`: creates, configures and returns a fresh `FrameworkApplication`.
- `FrameworkApplication::core()`: returns the underlying Core `Application` for the existing public Core API.
- `FrameworkApplication::state()`: reports Core's lifecycle state.
- `FrameworkApplication::boot()`: explicit Core bootstrap.
- `FrameworkApplication::httpKernel()`: returns the HTTP kernel after successful bootstrap.
- `FrameworkApplication::shutdown()`: delegates ordered shutdown to Core.

There is no service locator beyond Core's PSR-11 container, global singleton, filesystem scan, implicit provider
instantiation, environment-file loading or SAPI read during preset construction.

## Reuse and replacement

Framework registers no replacement container or HTTP implementation. Consumers can pass a preconfigured Core
`Container`; the HTTP provider validates/preserves a compatible shared PSR-17 factory. Optional services/providers
follow each library's existing replacement rules. Core rejects duplicate IDs and unresolved/cyclic provider
dependencies. Framework does not silently replace an existing service or disable a security check.

## Compatibility

The package targets PHP `>=8.1 <8.6`. Runtime constraints are narrow: Core and HTTP only. Development checks resolve
the stable optional packages listed in `require-dev` and run against PHP 8.1–8.5 on Ubuntu and Windows in CI.

## Deliberate limits

- This is not a Skeleton, Starter Kit, package discovery system or code generator.
- No default authentication, authorization, CSRF, session, tenant, cache, database or logging policy is selected.
- A configured provider can do its own I/O during Core bootstrap; Framework does not inspect third-party provider
  internals. The default preset/provider construction itself performs no filesystem, database or network I/O.
- Core's scopes define object lifetime, not authorization or tenant isolation. Applications must supply and enforce
  those boundaries.
- Version 0.1 candidate public compatibility remains subject to the independent P2 audit.
