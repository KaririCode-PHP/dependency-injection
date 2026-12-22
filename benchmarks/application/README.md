# A real application on each container

The same shop, with the same objects, dependencies, lifetimes and answers,
served by PHP-FPM on PHP 8.4 and 8.5. Only the container changes.

[../competition](../competition/README.md) isolates single operations of the
containers. This one says what a request of an application gains or loses.

## Results of 2026-12-22

KaririCode 5.3.1 on eight machines of GitHub, three rounds on each, PHP 8.4.29.
[Every table](results/2026-12-22-5.3.1/report.md), the raw data beside it, and
[the run](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/51164079671)
that made them.

| Container | Boot | Resolution | P50 | P95 | P99 | Requests/s | Peak memory | OPcache | First request |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Wired by hand | 15 µs | 220 µs | 535 µs | 642 µs | 698 µs | 2,794 | 380 KB | 6 KB | 7.8 ms |
| Symfony 8.2.2 | 26 µs | 232 µs | 559 µs | 679 µs | 736 µs | 2,666 | 385 KB | 531 KB | 14.7 ms |
| KaririCode 5.3.0 | 46 µs | 248 µs | 600 µs | 715 µs | 786 µs | 2,522 | 390 KB | 1,134 KB | 22.7 ms |
| Nette 3.2.9 | 32 µs | 258 µs | 594 µs | 715 µs | 763 µs | 2,513 | 401 KB | 458 KB | 13.4 ms |
| PHP-DI 7.1.2 | 42 µs | 261 µs | 607 µs | 720 µs | 769 µs | 2,486 | 389 KB | 971 KB | 19.0 ms |
| **KaririCode 5.3.1** | 47 µs | 291 µs | 647 µs | 762 µs | 817 µs | 2,344 | 431 KB | 1,201 KB | 23.6 ms |
| Laravel 13.48.0 | 120 µs | 384 µs | 826 µs | 1,007 µs | 1,069 µs | 1,758 | 746 KB | 265 KB | 13.3 ms |

What each differs from KaririCode 5.3.1 by, with the interval of 95% confidence:

| Container | Boot and resolution | P50 | Requests/s |
|---|---:|---:|---:|
| Wired by hand | −30.3% (−32.8 to −27.7) | −17.3% (−18.9 to −15.7) | +19.2% (+13.9 to +24.7) |
| Symfony | −23.8% (−25.6 to −22.0) | −13.6% (−14.6 to −12.5) | +13.7% (+9.3 to +18.4) |
| Nette | −14.3% (−16.0 to −12.6) | −8.2% (−9.3 to −7.1) | +7.2% (+5.1 to +9.4) |
| KaririCode 5.3.0 | −13.1% (−14.0 to −12.2) | −7.3% (−7.8 to −6.8) | +7.6% (+6.1 to +9.2) |
| PHP-DI | −10.5% (−11.4 to −9.7) | −6.2% (−6.7 to −5.7) | +6.1% (+4.8 to +7.4) |
| KaririCode 5.3.1, a second time | +0.2% (−0.4 to +0.7) | +0.2% (−0.4 to +0.7) | −0.3% (−0.7 to +0.2) |
| Laravel | +49.0% (+43.2 to +55.1) | +27.6% (+24.7 to +30.6) | −25.0% (−25.7 to −24.2) |

## What they say

- **In this application 5.3.1 is behind Symfony, Nette, PHP-DI and 5.3.0**, and
  ahead of Laravel. One constructor makes the difference to 5.3.0: the pipeline
  asks the container for its five middlewares, and at each question 5.3.1 reads
  the call stack to refuse a cycle
  ([ADR-013](../../docs/adr/ADR-013-direct-compiled-services-and-fibers.md)).
  It is 211,000 instructions in a request of 1.45 million, and the subject of
  [#21](https://github.com/KaririCode-PHP/dependency-injection/issues/21).
- **What is left without it, in 5.3.0, is the boot**: 20 µs more than Symfony's.
  The resolution takes 7% more than in Symfony, and less than in the others.
- **Most of a request is the application.** Wired by hand it takes 535 µs of the
  647, so no container can make this request more than 17% faster.
- **PHP 8.5.14 and 8.4.29 are level**: 1.2% at most in the container, and 1% in
  requests per second.
- **The processor decides how large a difference is, and not who is ahead.**
  Symfony serves 8% more requests than 5.3.1 on an EPYC 9V74, 18% on an EPYC
  7763 and 20% on a Xeon 6973P-C. One model gives the same within three points
  on every machine and in every run. Compare what was measured in one round.
- **KaririCode keeps the most in OPcache**, twice what Symfony does, and its first
  request, which finds OPcache empty, takes 9 ms more than Symfony's.
- [../competition](../competition/README.md) shows none of the first point: in its
  graphs no constructor asks the container.

## What runs

`app/` is a shop that knows only PSR-11. A request goes through five
middlewares (errors, request id, headers, API key, rate limit) to one of four
controllers, which read or write a SQLite database. Of ten requests, about
four show a product, two or three list a category, two or three ask for a
quote and one places an order, whose event has four listeners.

It uses what applications ask of a container:

- shared services, one object for each request and a new object for each
  service that needs it;
- a decorator (the cached catalog), a factory (the PDO connection and the
  settings) and a dependency that changes with who asks (the logger of the
  audit trail);
- a constructor that asks the container for what it runs (the pipeline, for
  its middlewares), and services asked for only when they are used (the
  controllers and the listeners).

`src/services.php` is the one table from which every container is set up, as
its documentation recommends for production. It has 60 modules of four classes
more, which stand for the rest of the application and which no request uses.

| Container | How it runs |
|---|---|
| `by-hand` | no package: the application alone, which is the floor |
| `kariricode` | the code of this checkout, compiled |
| `kariricode@TAG` | the code of that release |
| `symfony`, `nette`, `php-di` | compiled |
| `laravel` | registers the services in each request, because it does not compile |

**An image is made only if every container gives the same 206 answers and the
same objects as those wired by hand**: the same classes, holding each other in
the same way, and the same ones shared (`src/verify.php`). Six of the requests
are refusals: a bad key, body, product or path.

## How it is measured

- PHP-FPM with two workers, `php.ini-production` and the lines of `php.ini`:
  OPcache on without timestamps, JIT off, as PHP has it by default. Images,
  packages and Composer are pinned.
- A client sends what a web server sends, over a Unix socket, one connection
  for each request. PHP-FPM and the client have processors of their own.
- Each measurement starts a new PHP-FPM with a new copy of the database. It
  serves the 200 requests twice before it counts.
- P50, P95 and P99 come from 1,000 requests, one at a time. Throughput comes
  from 2,000 with four connections always open.
- The front controller times the container itself: its **boot** (the autoloader
  and what the application writes to have a container) and its **resolution**
  (all that is asked of it until the answer, the constructors included).
- The version of PHP alternates inside each round, and the order of the
  containers rotates from one round to the next.
- A value is the geometric mean of the rounds, so what two containers differ by
  is the mean of their ratios inside each round. The interval counts each
  machine once, because the rounds of one machine are alike.
- `kariricode` and the release with the same code are measured as if they were
  two packages. What they differ by is the noise.
- Valgrind counts the instructions that PHP-FPM executes for one request, which
  no other program on the machine changes.

A process that serves many requests with one container is not measured: only
KaririCode and Laravel have a lifetime for one request, so the others would not
be running the same application.

## Running it

It needs Docker and git, and PHP 8.4 or later for the report.

```bash
./bench build v5.3.1 v5.3.0        # this checkout and two releases, on both versions of PHP
WORKER_CPUS=2,3 CLIENT_CPUS=1 ./bench run results/mine 16
./bench count results/mine
php src/report.php results/mine
```

The workflow [benchmark.yml](../../.github/workflows/benchmark.yml) does the
same on eight machines of GitHub, 24 rounds in all: the kind of processor
changes a difference more than the round does.
