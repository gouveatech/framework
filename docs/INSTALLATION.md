# Installation

## Before the first release

`gouveatech/framework` is not yet available as a public Packagist release. Clone the canonical
repository and use Composer 2:

```sh
git clone https://github.com/gouveatech/framework.git
cd framework
composer install
composer check
```

The root package has no path repository. Its runtime dependencies are resolved from Packagist. The automated
consumer check installs the last commit of the local checkout and resolves every other package from Packagist.

## After the first release

The stable `composer require gouveatech/framework:<version>` command will be documented after a tag, GitHub Release,
Packagist indexing and public-consumer homologation exist. Until then, do not treat it as a public package.

## Platform

- PHP `>=8.1 <8.6`
- Composer 2
- HTTP requests use PSR-7/15 interfaces and the HTTP package's PSR-17 implementation by default
- SQLite is needed only by the development integration suite, not by the runtime package

## Development commands

```sh
composer validate --strict
composer lint
composer test
composer analyse
composer audit --locked
composer demo
composer consumer
```
