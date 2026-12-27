# gouveatech/framework v0.1.0

First release of the GouveaTech Framework: a small Composer package that joins GouveaTech Core and HTTP into one
application, with everything else opt-in.

```sh
composer require gouveatech/framework:^0.1
```

## Highlights

- `FrameworkPreset::create()` composes configuration, container, modules, providers, routes and middleware. Nothing is
  discovered, read from the environment or started implicitly.
- `boot()` and `shutdown()` are explicit. A failed boot leaves no usable kernel or container.
- Several applications can run in the same process, each with its own container and configuration.
- Services can ask for the application's `ConfigRepository`, `Container` or PSR-11 `ContainerInterface`.
- Tested with the published MVC, Console, Events, Logging, Cache, Session, Authentication, Authorization, DataLayer,
  Persistence, Multitenant and Validator packages. None of them is installed by default.

## Requirements

PHP 8.1 to 8.5. Tested on Ubuntu and Windows.

## Limits

- Authentication, authorization, CSRF, sessions and tenant isolation are not provided by default. The application
  installs and configures the packages it needs.
- Execution scopes control object lifetime. They are not an authorization or tenant boundary.
- If a provider fails while registering, Core does not call `shutdown()` on providers that had only been registered.
  Do not open connections, files or locks in `register()`.
