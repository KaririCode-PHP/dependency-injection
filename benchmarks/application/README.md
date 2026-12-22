# A real application on each container

The same shop, with the same objects, dependencies, lifetimes and answers,
served by PHP-FPM on PHP 8.4 and 8.5. Only the container changes.

[../competition](../competition/README.md) isolates single operations of the
containers. This one says what a request of an application gains or loses.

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
  containers rotates from one round to the next. A difference is the median of
  the ratios inside each round, with an interval of at least 95% confidence.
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
