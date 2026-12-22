# Container competition

The same object graph built by six packages, each set up as its
documentation recommends for production.

```bash
composer install --working-dir=benchmarks/competition
php benchmarks/competition/run.php
KDI_PACKAGE=../another-checkout php benchmarks/competition/run.php --only="KaririCode"
```

The packages are pinned by `composer.lock` and are not dependencies of
kariricode/dependency-injection.

| Column | What one operation does |
|---|---|
| request | boots the container and builds 60 shared services, what a PHP-FPM request pays |
| shared | asks for a shared service that already exists |
| fresh | builds one object with three shared dependencies |
| chain | builds ten objects, each holding the one before it |

## Results of 2026-12-22

PHP 8.4.28, OPcache on, JIT off, 2-core VM; fastest of 5 rounds of 7 samples,
one process per engine and round, in an order that rotates.

| Container | request | shared | fresh | chain |
|---|---:|---:|---:|---:|
| **KaririCode** | 10.8 µs | 71 ns | 289 ns | 766 ns |
| Symfony 8.2.2 | 7.5 µs | 67 ns | 206 ns | 489 ns |
| PHP-DI 7.1.2 | 26.8 µs | 68 ns | 1.6 µs | — |
| Nette 3.2.9 | 30.1 µs | 210 ns | 479 ns | — |
| **KaririCode, not compiled** | 201.8 µs | 64 ns | 1.1 µs | 6.3 µs |
| PHP-DI, not compiled | 321.7 µs | 57 ns | 1.7 µs | — |
| Laravel 13.48.0 | 224.4 µs | 148 ns | 3.6 µs | 15.9 µs |
| League 5.2.0 | 1,258.0 µs | 12.4 µs | 35.4 µs | 175.3 µs |
| Pimple 3.6.2 | 43.5 µs | 88 ns | 488 ns | 3.5 µs |

A dash is a lifetime the package does not have.

## Reading them

- Symfony is the fastest. Its container writes private services inside their
  consumers and has less to create on boot. The distance is 3.3 µs in a
  request that builds 60 services.
- Pimple does not compile and does not autowire: its factories are written
  by hand, so its `request` column is the price of closures, not of
  reflection.
- Differences under about 10% are within what two runs on this machine
  differ by. Compare columns, not runs.
