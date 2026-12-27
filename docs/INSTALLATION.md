# Installation

```sh
composer require gouveatech/framework
```

Add the optional packages your application uses with their own `composer require` commands. For production, use
`composer install --no-dev --classmap-authoritative`.

## Platform

- PHP `>=8.1 <8.6`
- Composer 2
- HTTP requests use PSR-7/15 interfaces and the HTTP package's PSR-17 implementation by default
- SQLite is needed only by the development integration suite, not by the runtime package

## Development commands

In a clone of the repository, after `composer install`:

```sh
composer validate --strict
composer lint
composer test
composer analyse
composer audit --locked
composer demo
composer consumer
```
