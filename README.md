# KaririCode Dependency Injection

[![CI](https://github.com/KaririCode-PHP/dependency-injection/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dependency-injection/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dependency-injection)](https://packagist.org/packages/kariricode/dependency-injection)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

PSR-11 container for PHP 8.4: auto-wiring, scopes, decorators, lazy services and definitions compiled to plain PHP.

Classes that receive their dependencies are easy to test and replace, but
something has to build them, in the right order and with the right lifetime.
This container does it: it reads constructor types, applies the bindings you
register, and can write the whole graph as PHP code for production.

Use it to wire an HTTP application, a console tool or a long-running worker, to
keep one instance per request or job, to swap an implementation for a single
consumer or in a test, or to offer the services of your own package through a
provider. It works alone, in any project that accepts PSR-11, and it is the
container that kariricode/framework applications boot on. It needs no framework
and no running service.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Service providers](#service-providers)
- [Registration](#registration)
- [Observability](#observability)
- [Compiled definitions](#compiled-definitions)
- [Attributes](#attributes)
- [Performance](#performance)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

A class whose constructor asks for other classes needs no registration: the
container builds it by its types. You register what types alone cannot say:
which class stands for an interface, how long an object lives, and which values
come from the environment. The same graph runs in two modes, resolved by
reflection while you develop and compiled to plain PHP (`new \Class(...)`) for
production, and the test suite compares the two.

| You want to | Use | See |
|---|---|---|
| build controllers and services from their constructor types | auto-wiring | [Usage](#usage) |
| choose the implementation of an interface, once or per consumer | bindings, contextual bindings | [Registration](#registration) |
| keep one instance per request, job or tenant in a worker | named scopes | [Registration](#registration) |
| add logging or caching around a service without changing it | decorators | [Registration](#registration) |
| put off the cost of a service that is seldom used | lazy services, deferred providers | [Registration](#registration), [Service providers](#service-providers) |
| ship a package that registers its own services | a service provider | [Service providers](#service-providers) |
| declare services on the classes, and scan or compile them | attributes, `container:compile` | [Attributes](#attributes) |
| resolve services in production without reflection | compiled definitions | [Compiled definitions](#compiled-definitions) |

Component providers type against the `BindableContainer` and `ServiceProvider`
contracts of kariricode/contract, so the providers of the KaririCode packages
register here as they are. Reading configuration and environment variables
stays with the application (kariricode/configurator and kariricode/dotenv do
that), and so does deciding when a scope begins and ends.

## Features

**Describing services** ([Registration](#registration))

- **Bindings**: a class, an alias, a factory that receives the container, or a
  ready value of any type. Registering an id twice is refused; replacing it is a
  separate, explicit call
  ([ADR-003](docs/adr/ADR-003-immutable-binding-graph.md)).
- **Lifetimes**: a new object each time (the default), one per container, or one
  per named scope that you open and close. A shared service cannot take one that
  belongs to a scope, because it would keep it for the next requests
  ([ADR-012](docs/adr/ADR-012-graph-checked-before-compiling.md)).
- **Contextual bindings**: another implementation for one consumer.
- **Injection by id**: `#[Inject]` on a parameter, for the cases in which its
  type is not enough.
- **Decorators**: one or more wrappers around a service, ordered by priority.
- **Tags**: every service with a tag, as a list, for middlewares or handlers.
- **Lazy services**: PHP 8.4 lazy objects that run the constructor on first use,
  without generated proxy classes
  ([ADR-001](docs/adr/ADR-001-native-lazy-objects.md)).

**Using the container**

- **PSR-11**: `get()` and `has()`, with the exceptions that PSR-11 defines.
- **One-off builds and calls**: build an object with some arguments of your own,
  or call any function with its dependencies filled in
  ([Registration](#registration)).
- **Failures you can act on**: a cycle is reported with its chain, and each
  exception has a stable code ([Errors](#errors)).

**Organising an application**

- **Service providers**: groups of registrations with a boot step, or deferred
  until one of their services is first requested
  ([Service providers](#service-providers)).
- **Attributes**: lifetime, tags, decorators and laziness declared on the class,
  registered from a list of names or from a scan
  ([Attributes](#attributes)).

**Production and diagnosis**

- **Compiled definitions**: class bindings, decorators, scopes and tags written
  as a PHP class. A class that needs something nothing provides, a cycle between
  classes, or a shared service that would keep one of a scope, is refused when
  you compile
  ([ADR-012](docs/adr/ADR-012-graph-checked-before-compiling.md)).
- **Fibers**: a container may be shared; a scope belongs to the Fiber that opened
  it ([ADR-013](docs/adr/ADR-013-direct-compiled-services-and-fibers.md)).
- **Events**: each build with its duration, and each failure, to any PSR-14
  dispatcher ([Observability](#observability)).
- **Building blocks**: the binding registries, the argument resolver, the
  compiler and the lazy object factory are public types, for tools of your own
  ([SPEC-001](docs/spec/SPEC-001-dependency-injection.md)).

| Optional integration | Adds |
|---|---|
| kariricode/class-discovery | finds the classes with attributes in your directories ([Attributes](#attributes)) |
| kariricode/console | the `container:compile` command ([In an application](#in-an-application)) |
| a PSR-14 dispatcher | receives the events ([Observability](#observability)) |

## Requirements

Requires PHP 8.4, `ext-tokenizer` (enabled by default), `kariricode/contract ^2.11`, `kariricode/exception ^3.0`, `psr/container ^2.0` and `psr/event-dispatcher ^1.0`.

## Installation

```bash
composer require kariricode/dependency-injection
```

## Usage

Save this as `example.php` next to `vendor/` and run `php example.php`. The
container finds out by itself that `Welcome` needs a `Greeting`, and shares the
one that was registered:

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\DependencyInjection\Core\Container;

final readonly class Greeting
{
    public function __construct(public string $message) {}
}

final readonly class Welcome
{
    public function __construct(public Greeting $greeting) {}
}

$container = new Container();
$container->singleton(Greeting::class, static fn(): Greeting => new Greeting('Hello, KaririCode!'));

$welcome = $container->get(Welcome::class);

assert($welcome->greeting === $container->get(Greeting::class));
assert($welcome->greeting->message === 'Hello, KaririCode!');
echo $welcome->greeting->message, PHP_EOL;
```

It prints `Hello, KaririCode!`. An application binds its interfaces and the
values that come from the environment:

```php
// illustrative — FileLogger, SmtpMailer and the other classes are your application's
use KaririCode\DependencyInjection\Core\Container;

$container = new Container();
$container->bind(LoggerInterface::class, FileLogger::class, singleton: true);
$container->bind(CacheInterface::class, static fn(Container $c): RedisCache => new RedisCache($c->get('redis.dsn')));
$container->instance('redis.dsn', getenv('REDIS_DSN'));

$mailer = $container->get(SmtpMailer::class); // auto-wired
```

## Service providers

```php
// illustrative — RateLimiter and $container are your application's
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

final class RateLimiterServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(RateLimiterRegistry::class, RateLimiterRegistry::class, singleton: true);
        $container->instance('rate_limits.api', 600);
    }

    public function boot(): void {}
}

$container->addProvider(new RateLimiterServiceProvider());
$container->boot();
```

Implement `KaririCode\DependencyInjection\Provider\DeferredProvider` (adds `provides(): array`) to register a provider only when one of its ids is first requested.

## Registration

```php
// illustrative — the bound classes and $container are your application's
$container->bind(Handler::class);                                    // new instance per get()
$container->bind(Connection::class, PgConnection::class, singleton: true);
$container->singleton(Clock::class, SystemClock::class);              // same as singleton: true
$container->scoped(RequestContext::class, scope: 'request');          // one per active scope
$container->lazy(ReportGenerator::class);                             // lazy ghost, singleton
$container->instance('feature.flags', ['beta' => false]);             // any value, null included

$container->when(ApiController::class)->needs(CacheInterface::class)->give(RedisCache::class);
$container->decorate(LoggerInterface::class, TimestampLogger::class, priority: 20);
$container->tag('auth.mw', 'middleware');
$container->replace(LoggerInterface::class, NullLogger::class);       // explicit override
```

`bind()` treats a closure, an array callable, an invokable object or a `'Class::method'` string as a factory that receives the container; a class name is auto-wired; any other string is an alias of another id. A plain function name is an alias, not a factory: wrap it as `my_factory(...)`. Binding an id twice throws `BindingException` 3100 — use `replace()`.

```php
// illustrative — continues the scoped binding above
$container->beginScope('request');
$context = $container->get(RequestContext::class);   // same instance until endScope()
$container->endScope('request');

$container->call(fn(LoggerInterface $logger, string $message) => $logger->log($message), ['message' => 'hi']);
$report = $container->make(ReportGenerator::class, ['format' => 'pdf']);   // always new, not cached
```

A `singleton()` whose constructor takes a `scoped()` service would keep the object of the first request and use it in the next ones. The container refuses it with `CaptiveDependencyException` 3122, and so does the compiler. Register it with `scoped()` too, or pass the scoped service to the method that uses it.

## Observability

```php
// illustrative — $psr14Dispatcher is your application's PSR-14 dispatcher
use KaririCode\DependencyInjection\Core\Container;

$container = new Container($psr14Dispatcher);
```

`ServiceResolved(id, nanoseconds)` is dispatched after each build and `ResolutionFailed(id, code, exception class)` once per failing `get()`, without messages. Cached singletons are not reported, and without a dispatcher nothing is measured.

## Compiled definitions

```php
// illustrative — a build step; $container is your application's
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;

// build or deploy step
new ContainerCompiler()->compile($container->freeze(), __DIR__ . '/var/cache/CompiledServices.php');

// production bootstrap
require __DIR__ . '/var/cache/CompiledServices.php';
$container = Container::fromCompiled(new \KaririCode\DependencyInjection\Compiled\CompiledServices(), $psr14Dispatcher);

// factories, pre-built objects, closure contextual bindings and instance() values are runtime-only
$container->instance('redis.dsn', getenv('REDIS_DSN'));
$container->bind(CacheInterface::class, static fn(Container $c): RedisCache => new RedisCache($c->get('redis.dsn')));
assert([] === $container->missingRuntimeBindings());
```

## Attributes

```php
// illustrative — LoggerInterface is your application's interface
use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;

#[Singleton(id: LoggerInterface::class)]
final class FileLogger implements LoggerInterface {}

#[Decorator(LoggerInterface::class, priority: 10)]
final class CachingLogger implements LoggerInterface
{
    public function __construct(private LoggerInterface $inner) {}
}

new ClassDiscoveryBridge($container)->registerFromClassNames([FileLogger::class, CachingLogger::class]);
```

With `kariricode/class-discovery` installed, a scan finds the classes. Filtered by the bridge's attributes, it loads only the ones that declare a service:

```php
// illustrative — scans your application's src/
use KaririCode\ClassDiscovery\Core\Scanner\AttributeScanner;

$found = new AttributeScanner()->scanForAttributes(ClassDiscoveryBridge::ATTRIBUTES, [__DIR__ . '/src']);
new ClassDiscoveryBridge($container)->registerFromDiscovery($found);
```

Each call registers the whole batch or, when it refuses a class, nothing ([ADR-011](docs/adr/ADR-011-discovered-services-are-one-batch.md)).

### In an application

`DiscoveredContainer` joins the scan and the compiled container ([ADR-014](docs/adr/ADR-014-the-container-of-an-application.md)). In `config/container.php` of an application made by `kcli new`:

```php
// illustrative — the lines that change in your application
use KaririCode\DependencyInjection\Integration\Console\CompileContainerCommand;
use KaririCode\DependencyInjection\Integration\DiscoveredContainer;

$commands = [CompileContainerCommand::class]; // needs kariricode/console

// in place of new Container():
$container = new DiscoveredContainer([$root . '/src'], $root . '/var/cache/container.php')->load();
```

A class of `src/` with `#[Singleton]`, `#[Scoped]` or `#[Transient]` is then a service. In production, `php bin/console container:compile` on each deployment writes the file, and the next requests neither scan nor reflect those services. It exits 1 when a service needs something that nothing provides. In development, delete the file to scan again.

## Performance

Version 5.4.1 avoids redundant compiled-definition lookup in uncompiled
containers and scope invalidation bookkeeping before the first scope. The
container still invalidates active scopes, including Fiber-owned scopes and
instances whose factories are already running. No change to the public API
or application configuration is needed.

These numbers compare containers on the same graph, each set up as its
documentation recommends for production. Compare columns, not runs.

| Container | Boot and build 60 services | Request to an application of 301 services | Requests/s of an application under PHP-FPM |
|---|---:|---:|---:|
| KaririCode | 9.3 µs | 18.4 µs | 3,261 |
| Symfony 8.2.2 | 9.2 µs | 20.9 µs | 3,564 |
| Nette 3.2.9 | 38.3 µs | 68.5 µs | 3,350 |
| PHP-DI 7.1.2 | 32.5 µs | 52.2 µs | 3,264 |
| Pimple 3.6.2 | 54.5 µs | 126.8 µs | — |
| Laravel 13.48.0 | 286.6 µs | 536.1 µs | 2,391 |

- The first two columns are KaririCode 5.3.0 on PHP 8.4.28, OPcache on, JIT off,
  on a 2-core VM. [benchmarks/competition](benchmarks/competition/README.md) has
  the other operations, the protocol and how to run it.
- The last column is the code that follows 5.3.2 on PHP 8.4.29, in an
  application whose pipeline asks the container for its middlewares.
  [benchmarks/application](benchmarks/application/README.md) explains the
  differences, and gives latency and memory on PHP 8.4 and 8.5.
- Without compiling, KaririCode takes 264.1 µs and 534.9 µs in the first two
  columns: compile for production.

`composer bench` compares the runtime and the compiled container on your machine
([SPEC-001 §11](docs/spec/SPEC-001-dependency-injection.md)).
`composer perf-cachegrind`, where Valgrind is installed, counts the instructions
of the operations in
[tools/quality/devkit-instructions.php](tools/quality/devkit-instructions.php) and
fails when they grow more than 1% over the
[committed baseline](tools/quality/devkit-instructions.json).

## Limits

- Dependencies enter through constructors, factories and the parameters of
  `call()`; properties and setters are not injected. A parameter with a scalar or
  a union type needs `#[Inject]`, a factory, a default value or an argument of
  yours; without one, a nullable parameter receives null and any other throws ([SPEC-001 §2](docs/spec/SPEC-001-dependency-injection.md)).
- Compiled definitions do not follow the source: compile again on each
  deployment, or a changed constructor meets the old code. `DiscoveredContainer`
  scans the directories at every boot while the compiled file is missing
  ([ADR-014](docs/adr/ADR-014-the-container-of-an-application.md)).
- `lazy()` takes only instantiable user-defined classes: a factory or a pre-built instance cannot be lazy ([ADR-001](docs/adr/ADR-001-native-lazy-objects.md)).
- A lazy ghost initialises on the first access to its state: a method that reads no property runs on the uninitialised object ([ADR-001](docs/adr/ADR-001-native-lazy-objects.md)).
- The compiled container covers class bindings only: factories, pre-built objects, closure contextual bindings and `instance()` values stay runtime state ([ADR-002](docs/adr/ADR-002-compiled-container.md)). Lazy services, and those with an argument that only the running application knows, are still built by reflection. What is bound at run time takes the place of what was compiled, except a contextual binding, which has to exist when compiling.
- Fibers may share a container: a scope belongs to the Fiber that began it, and two of them may each run the constructor of a shared service that suspends, though both get the same object. A Swoole coroutine is not a Fiber: build the shared services before sharing the container ([ADR-013](docs/adr/ADR-013-direct-compiled-services-and-fibers.md)).
- The container does not put a service of a scope into a shared one. It does not check what a factory or a constructor asks it for, nor a service of one scope that takes one of another, because it does not know which of the two scopes ends first ([ADR-012](docs/adr/ADR-012-graph-checked-before-compiling.md)).
- There is no metrics port: observation is through events ([ADR-006](docs/adr/ADR-006-observability-events.md)).

## Errors

Every exception implements `Psr\Container\ContainerExceptionInterface`, `DependencyInjectionException` and one family of kariricode/contract, through the kariricode/exception base of that family. `$e->errorCode` is the `DiCode` case and `getCode()` its number; messages start with `[DI_31xx]` (ADR-009). Each named constructor states one rule and sets typed data — `$serviceId`, `$concrete`, `$decorator`, `$scope`, `$consumer`, `$path`, `$generatedLine`, `$chain` — that a handler reads instead of the message; the rules of each code are in [SPEC-001 §6](docs/spec/SPEC-001-dependency-injection.md) (ADR-010).

| Exception | Codes | Family | When |
|---|---|---|---|
| `NotFoundException` | 3110, 3114 | `NotFound` | the requested id is unknown or not instantiable |
| `ContainerException` | 3111–3113, 3115 | `ContainerFailure` | a bound entry cannot be built (3115: a dependency is missing) |
| `CircularDependencyException` | 3150 | `ContainerFailure` | a cycle; the message shows the chain |
| `ScopeException` | 3120–3121 | `ContainerFailure` | scope not active or already active |
| `CaptiveDependencyException` | 3122 | `ContainerFailure` | a shared service that would keep one of a scope |
| `BindingException` | 3100–3107 | `Configuration` | invalid, duplicate or missing registration; write after `freeze()` |
| `CompilationException` | 3130–3133 | `Configuration` | the graph cannot be compiled or written |
| `AttributeException` | 3160–3162 | `Configuration` | invalid attribute combinations |
| `IncompleteGraphException` | 3134 | `Configuration` | a graph to compile that nothing completes |
| `UnnamedMetadataException` | 3163 | `Configuration` | a discovery entry that names no class |
| `IncompleteDiscoveryException` | 3164 | `Configuration` | a scan that failed on some of its files |

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | DI 3100–3169 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map). The records of earlier
versions stay in [docs/quality](docs/quality).

## Compatibility

The 44 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). 5.4.0 makes one exception, because the object came out wrong: in a compiled container `make()` refuses a class that is bound to the id of a factory or of an `instance()` value, as the container that is not compiled always did ([ADR-015](docs/adr/ADR-015-compiled-services-are-built-in-place.md)). 5.5.0 makes another: `make()` refuses the id of an `instance()` value with `BindingException` 3101, as it refuses a factory, and no longer with `NotFoundException` 3110, which said that the id is not in the container. 5.5.0 is stricter in one thing, because data of one request reached the next: a shared service that takes one of a scope is refused with `CaptiveDependencyException` 3122 ([ADR-012](docs/adr/ADR-012-graph-checked-before-compiling.md)). The 7 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`). Install once the release that [ci.yml](.github/workflows/ci.yml) pins
by version and SHA-256, then run:

```bash
composer install     # the runtime, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
composer bench       # the runtime and the compiled container, compared
```

| Gate (Spec 4.11.0 §29.1) | Command | Budget |
|---|---|---|
| Tests (unit, integration, conformance) | `composer test` | all pass |
| Static analysis | `composer phpstan` · `composer psalm` | level max · level 1 |
| Coding standard | `composer cs-check` | PER-CS 3.0 |
| Complexity | `composer complexity` | §13 budgets; one accepted breach (ADR-008) |
| Mutation testing | `composer mutation` | MSI ≥ 80 |
| Security | `composer security` | audit of the runtime and toolchain locks, secret scan, fail-closed tests |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4; ADR-010) |

CI also runs `kcode spec:check` and `kcode docs:examples:run`, the checks of §29.1 that have no Composer script here; `composer perf-cachegrind` needs Valgrind, which CI does not install. The measured results are in [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

## Documentation

| Document | Topic |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-dependency-injection.md) | Architecture, contracts, error model, conformance |
| [ADR-001](docs/adr/ADR-001-native-lazy-objects.md) | Native lazy ghosts |
| [ADR-002](docs/adr/ADR-002-compiled-container.md) | Compiled definitions by composition |
| [ADR-003](docs/adr/ADR-003-immutable-binding-graph.md) | Immutable binding graph |
| [ADR-004](docs/adr/ADR-004-psr11-errors-and-cycle-guard.md) | PSR-11 errors and the cycle guard |
| [ADR-005](docs/adr/ADR-005-contract-2.11-alignment.md) | kariricode/contract 2.11 alignment |
| [ADR-006](docs/adr/ADR-006-observability-events.md) | P5 through PSR-14 events |
| [ADR-007](docs/adr/ADR-007-quality-gates-and-supply-chain.md) | Gates and supply chain |
| [ADR-008](docs/adr/ADR-008-toolchain-through-kcode.md) | The toolchain through KaririCode Devkit |
| [ADR-009](docs/adr/ADR-009-exceptions-and-the-di-code-block.md) | Exceptions on the kariricode/exception bases, codes in `DiCode` |
| [ADR-010](docs/adr/ADR-010-specification-4.8.1-failures-and-lanes.md) | Specification 4.8.1: one rule per named constructor, typed failure data, two lane modes |
| [ADR-011](docs/adr/ADR-011-discovered-services-are-one-batch.md) | Discovered services are checked as one batch |
| [ADR-012](docs/adr/ADR-012-graph-checked-before-compiling.md) | The graph is checked before it is compiled |
| [ADR-013](docs/adr/ADR-013-direct-compiled-services-and-fibers.md) | Compiled services build each other, and Fibers share a container |
| [ADR-014](docs/adr/ADR-014-the-container-of-an-application.md) | The container of an application |
| [ADR-015](docs/adr/ADR-015-compiled-services-are-built-in-place.md) | Compiled services are built in place |
| [Documentation index](docs/README.md) | Every document, quality records included |
| [CHANGELOG](CHANGELOG.md) · [CONTRIBUTING](CONTRIBUTING.md) · [SECURITY](SECURITY.md) | |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/dependency-injection/issues);
pull requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
