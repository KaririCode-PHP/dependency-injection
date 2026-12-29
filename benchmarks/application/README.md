# A real application on each container

The same shop, with the same objects, dependencies, lifetimes and answers,
served by PHP-FPM on PHP 8.4 and 8.5. Only the container changes.

[../competition](../competition/README.md) isolates single operations of the
containers. This one says what a request of an application gains or loses.

## Results of 2026-12-23

The code that follows 5.3.2, on eight machines of GitHub, three rounds on each,
PHP 8.4.29. [Every table](results/2026-12-23-after-5.3.2/report.md), where 5.3.2
is `kariricode@65a43e7`, the raw data beside it, and
[the run](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/51357692112)
that made them.

They were measured with `kariricode/exception` 2.2.2. Since 5.4.0 this package
needs 3.x, so the lock of the benchmark has 3.0.1 now, for the older releases too.

| Container | Boot | Resolution | P50 | P95 | P99 | Requests/s | Peak memory | OPcache | First request |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Wired by hand | 15 µs | 181 µs | 441 µs | 530 µs | 571 µs | 3,708 | 380 KB | 6 KB | 6.5 ms |
| Symfony 8.2.2 | 26 µs | 194 µs | 470 µs | 563 µs | 605 µs | 3,564 | 385 KB | 531 KB | 12.7 ms |
| Nette 3.2.9 | 32 µs | 219 µs | 506 µs | 609 µs | 650 µs | 3,350 | 401 KB | 458 KB | 11.4 ms |
| PHP-DI 7.1.2 | 42 µs | 230 µs | 529 µs | 625 µs | 668 µs | 3,264 | 389 KB | 971 KB | 16.2 ms |
| **KaririCode, after 5.3.2** | 42 µs | 224 µs | 525 µs | 621 µs | 664 µs | 3,261 | 390 KB | 1,234 KB | 21.5 ms |
| KaririCode 5.3.0 | 47 µs | 215 µs | 520 µs | 617 µs | 664 µs | 3,252 | 390 KB | 1,134 KB | 19.9 ms |
| KaririCode 5.3.2 | 48 µs | 224 µs | 529 µs | 625 µs | 667 µs | 3,241 | 390 KB | 1,228 KB | 21.5 ms |
| KaririCode 5.3.1 | 49 µs | 258 µs | 570 µs | 666 µs | 708 µs | 3,034 | 431 KB | 1,201 KB | 21.0 ms |
| Laravel 13.48.0 | 115 µs | 335 µs | 728 µs | 879 µs | 926 µs | 2,391 | 746 KB | 265 KB | 11.3 ms |

What each differs from the first KaririCode by, with the interval of 95%
confidence:

| Container | Boot and resolution | P50 | Requests/s |
|---|---:|---:|---:|
| Wired by hand | −26.6% (−30.8 to −22.2) | −16.1% (−19.4 to −12.6) | +13.7% (+9.6 to +17.9) |
| Symfony | −17.5% (−20.2 to −14.6) | −10.5% (−12.7 to −8.3) | +9.3% (+6.6 to +12.0) |
| Nette | −5.8% (−8.4 to −3.2) | −3.6% (−5.2 to −2.0) | +2.7% (+0.8 to +4.6) |
| KaririCode 5.3.0 | −1.7% (−2.1 to −1.3) | −0.9% (−1.3 to −0.4) | −0.3% (−3.4 to +3.0) |
| PHP-DI | +1.9% (+0.8 to +3.0) | +0.7% (−0.2 to +1.5) | +0.1% (−0.6 to +0.7) |
| KaririCode 5.3.2 | +1.9% (+1.3 to +2.5) | +0.8% (+0.5 to +1.2) | −0.6% (−1.3 to +0.0) |
| KaririCode 5.3.1 | +15.0% (+13.2 to +16.8) | +8.6% (+7.2 to +10.1) | −7.0% (−8.7 to −5.2) |
| Laravel | +69.0% (+66.2 to +71.8) | +38.7% (+37.3 to +40.2) | −26.7% (−28.6 to −24.7) |

## What they say

- **5.3.2 took back what 5.3.1 had cost.** The constructor of the pipeline asks
  the container for its five middlewares. At each question 5.3.1 read the call
  stack to refuse a cycle; since 5.3.2 the generated code says who asks
  ([ADR-013](../../docs/adr/ADR-013-direct-compiled-services-and-fibers.md)).
  Of the 211,000 instructions of a request that 5.3.1 added, 25,000 are left.
- **What 5.3.1 and 5.3.2 corrected costs 10 µs of a request**, 4% of what the
  container takes in 5.3.0, which builds a service twice when such a
  constructor closes a cycle.
- **The boot after 5.3.2 is 11% shorter**, with two factories, one decorator and
  288 compiled services
  ([ADR-015](../../docs/adr/ADR-015-compiled-services-are-built-in-place.md)).
  [A larger application](../competition/README.md#the-boot-of-a-larger-application)
  gains more.
- **It is level with PHP-DI, and behind Nette and Symfony.** Symfony takes 17 µs
  less to boot and 30 µs less to resolve.
- **Most of a request is the application.** Wired by hand it takes 441 µs of the
  525, so no container can make this request more than 16% faster.
- **PHP 8.5.14 and 8.4.29 are level**: 2% at most, in the container and in
  requests per second.
- **The processor decides how large a difference is, and not who is ahead.**
  Symfony serves 4% more requests on an EPYC 9V74, and 10% more on an EPYC 7763
  and on a Xeon 6975P-C. One model gives the same within two points in every
  run. Compare what was measured in one round.
- **KaririCode keeps the most in OPcache**, over twice what Symfony does, and its first
  request, which finds OPcache empty, takes 9 ms more than Symfony's.

[The results of 2026-12-22](results/2026-12-22-5.3.1/report.md) are those of
5.3.1, on other machines. In them the checkout and `v5.3.1` have the same code
and are measured as if they were two packages: they differ by 0.2% in the
container and by 0.3% in requests per second, which is the noise.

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
| `kariricode@TAG` | the code of that release, or of that commit |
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
