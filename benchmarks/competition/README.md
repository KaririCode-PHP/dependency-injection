# Container competition

The same object graphs built by six packages, each set up as its
documentation recommends for production.

```bash
composer dump-autoload --optimize
composer install --optimize-autoloader --working-dir=benchmarks/competition
php benchmarks/competition/run.php
KDI_PACKAGE=../another-checkout php benchmarks/competition/run.php --only="KaririCode"
```

The packages are pinned by `composer.lock` and are not dependencies of
kariricode/dependency-injection.

These are single operations, on graphs where no constructor asks the container.
[../application](../application/README.md) measures the requests of an
application that has one.

| Column | What one operation does |
|---|---|
| request | boots the container and builds 60 shared services that depend on each other |
| application | boots a container of 301 services and asks for what one of its requests uses: a kernel, six middlewares, a controller and three listeners |
| first | the operation of `request` in a new php-cgi request, which has to load its classes, as under PHP-FPM |
| shared | asks for a shared service that already exists |
| fresh | builds one object with three shared dependencies |
| chain | builds ten objects, each holding the one before it |

## Results of 2026-12-22

KaririCode 5.3.0, PHP 8.4.28, OPcache on, JIT off, 2-core VM; one process per
package and round, in an order that rotates. The table keeps the fastest
sample: of 9 rounds in the first three columns and of 4 in the others, with 7
samples in each round.

| Container | request | application | first | shared | fresh | chain |
|---|---:|---:|---:|---:|---:|---:|
| **KaririCode** | 9.3 µs | 18.4 µs | 45.9 µs | 74 ns | 325 ns | 711 ns |
| Symfony 8.2.2 | 9.2 µs | 20.9 µs | 39.9 µs | 72 ns | 261 ns | 637 ns |
| PHP-DI 7.1.2 | 32.5 µs | 52.2 µs | 134.2 µs | 72 ns | 1.8 µs | — |
| Nette 3.2.9 | 38.3 µs | 68.5 µs | 117.3 µs | 263 ns | 615 ns | — |
| **KaririCode, not compiled** | 264.1 µs | 534.9 µs | 692.9 µs | 75 ns | 1.3 µs | 8.0 µs |
| PHP-DI, not compiled | 367.5 µs | 550.2 µs | 763.2 µs | 72 ns | 1.9 µs | — |
| Laravel 13.48.0 | 286.6 µs | 536.1 µs | 663.1 µs | 191 ns | 4.1 µs | 20.2 µs |
| League 5.2.0 | 1,443.7 µs | 3,717.6 µs | 4,405.7 µs | 15.5 µs | 41.7 µs | 227.6 µs |
| Pimple 3.6.2 | 54.5 µs | 126.8 µs | 123.4 µs | 97 ns | 619 ns | 3.5 µs |

A dash is a lifetime the package does not have.

## Reading them

- KaririCode and Symfony are level on the 60 services. On the application
  KaririCode takes 12% less time and 10% fewer instructions.
- Symfony is faster when nothing is shared: 20% in `fresh`, 10% in `chain`.
- `first` varies most: two runs gave 45.9 and 46.4 µs for KaririCode, 39.9 and
  47.8 µs for Symfony. Counted by Valgrind, KaririCode takes 9% fewer
  instructions there ([ADR-015](../../docs/adr/ADR-015-compiled-services-are-built-in-place.md)).
- Pimple does not compile and does not autowire: its factories are written
  by hand, so its `request` column is the price of closures, not of
  reflection.
- Differences under about 10% are within what two runs on this machine
  differ by. Compare columns, not runs.

## A constructor that asks the container

`reentry.php` serves the request of `application` when some of the
constructors it runs take the container. It needs Valgrind and prints
instructions, which nothing else on the machine changes.

```bash
php benchmarks/competition/reentry.php
KDI_PACKAGE=../another-checkout php benchmarks/competition/reentry.php
```

| Instructions of one request, PHP 8.4.29 | 5.3.0 | 5.3.1 | 5.3.2 |
|---|---:|---:|---:|
| No constructor takes the container | 198,263 | 197,909 | 198,084 |
| 5 take it and ask for a service | 226,125 | 431,534 | 258,297 |
| 20 take it and ask for a service | 309,594 | 1,422,458 | 435,096 |
| 20 take it and ask for nothing | 232,758 | 275,209 | 314,482 |

PHP 8.5.14 gives the same within 1%. 5.3.0 has the lowest counts because it
does not refuse the cycle that such a constructor may close: it builds a
service twice
([ADR-013](../../docs/adr/ADR-013-direct-compiled-services-and-fibers.md)).

## The boot of a larger application

`boot.php` counts the instructions of a request that boots the container,
registers its factories and asks for nothing. It needs php-cgi, which starts
each request anew, and Valgrind.

```bash
php benchmarks/competition/boot.php
KDI_PACKAGE=../another-checkout php benchmarks/competition/boot.php
```

| Instructions of one boot, PHP 8.4.29 | 5.3.2 | After it |
|---|---:|---:|
| 300 services | 104,320 | 104,803 |
| 3,000 services | 125,920 | 126,424 |
| 300 services, a factory | 167,722 | 139,323 |
| 3,000 services, a factory | 449,058 | 160,942 |
| 300 services, a decorator | 127,399 | 116,189 |
| 300 services, 50 decorators | 744,042 | 224,939 |
| 300 services, 50 contextual bindings | 322,533 | 323,027 |

[ADR-015](../../docs/adr/ADR-015-compiled-services-are-built-in-place.md) says
what changed after 5.3.2.
