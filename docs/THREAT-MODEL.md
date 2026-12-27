# Threat Model

## Scope

This model covers `FrameworkPreset` and its composition boundary. Core, HTTP, and optional packages retain their own
security models. Framework does not certify their behavior or make an application secure by itself.

## Assets and trust boundaries

- Application configuration, container bindings, provider/module instances and route declarations are trusted code
  supplied by the host application.
- HTTP request messages and route parameters are untrusted input handled by the HTTP package and application.
- Environment values can contain secrets. The preset default is an empty immutable `Environment`; callers may pass
  a reviewed environment explicitly.
- Tenant, identity, authorization, database, session and cache state are absent unless the application explicitly
  installs and configures the corresponding packages and adapters.

## Controls

- Modules, providers and middleware must be explicit interface instances in list order. Framework does not scan
  `vendor/`, class names, superglobals or arbitrary directories.
- Core validates module versions, duplicate IDs, required module/provider dependencies and provider cycles.
- Each `FrameworkPreset::create()` makes fresh Core, container and configuration objects unless the caller explicitly
  supplies instances. There is no mutable static state. A container already used by another application is rejected,
  because closing it would affect both.
- Bootstrap is explicit and fail-closed. Core marks failed initialization as `FAILED`, attempts reverse cleanup for
  providers that began boot, closes the container and raises a bootstrap exception.
- HTTP provider defaults to non-debug error responses. Debug output and a failure reporter require explicit inputs.
- Per-request dispatch uses Core `ExecutionScope`; Framework does not copy tenant, identity or request values between
  requests/Fibers.
- A caller-supplied PSR-17 factory must implement all six HTTP factory interfaces and resolve as the same object
  under each registered contract.

## Main threats and limits

| Threat | Treatment | Limit |
|---|---|---|
| Accidental activation of an optional package | Optional providers/modules are only registered from explicit objects. | Composer installation does not imply safe configuration; provider code is trusted application code. |
| Invalid provider/module arrays | Shape and instance types are validated before constructing Core. | Deeper dependencies are checked by Core at bootstrap. |
| Missing dependency, duplicate provider or cycle | Core bootstrap rejects it; no partially running application is returned. | Core exception details remain for restricted diagnostics and should not be exposed publicly. |
| Service replacement conflict | Container is supplied before bootstrap; provider rules decide whether a prebinding is accepted. | Framework cannot make a provider replaceable if that provider's public contract rejects collisions. |
| Tenant or authorization confusion | No default identity, tenant or permission is inferred. | Core scope is not an authorization or tenant boundary. Applications must use their security packages and trusted adapters. |
| Service built with an empty configuration | The application's own configuration and container are registered, so autowiring cannot create empty ones. | Other unregistered concrete classes are still autowired by Core with their default values. |
| I/O or global state on package load | Autoload declares classes only; preset construction creates objects and registers contracts. | Explicit optional providers may perform I/O during their own register/boot methods. |
| Secret disclosure via debug output | HTTP debug is false by default. No secret or key is generated/stored by Framework. | Host reporters, provider logs and exception handling need their own redaction policy. |

## Verification status

The suite covers explicit bootstrap, failed boot and shutdown, simultaneous applications, HTTP request scopes, invalid
inputs, login, authorization and tenant isolation through HTTP requests, database rollback, and a runtime-only consumer.
It uses synthetic data and temporary SQLite databases. It does not prove production configuration, real customer data
handling, deployment security or third-party provider behavior outside the exercised cases.
