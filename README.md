# KaririCode Dependency Injection

[![CI](https://github.com/KaririCode-PHP/dependency-injection/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dependency-injection/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dependency-injection)](https://packagist.org/packages/kariricode/dependency-injection)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

PSR-11 container for PHP 8.4 that implements kariricode/contract's `BindableContainer`: auto-wiring, contextual bindings, decorators, named scopes, deferred providers, native lazy ghosts, PSR-14 events and ahead-of-time compiled definitions.

## Contents

- [Overview](#overview)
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

Component providers type against `KaririCode\Contract\DI\BindableContainer` and `ServiceProvider`; this package is the container behind those contracts. Services are resolved from bindings or by auto-wiring constructors, and the same graph can be compiled into plain PHP (`new \Class(...)`) for production. Runtime and compiled modes are tested against each other.

## Requirements

Requires PHP 8.4, `ext-tokenizer` (enabled by default), `kariricode/contract ^2.11`, `kariricode/exception ^2.0.2`, `psr/container ^2.0` and `psr/event-dispatcher ^1.0`.

## Installation

```bash
composer require kariricode/dependency-injection
```

## Usage

After installation, save this example as `example.php` and run
`php example.php`. The container resolves a typed constructor dependency
and shares the explicitly registered singleton.

```php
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
echo $welcome->greeting->message;
```

For a standalone application, include `require __DIR__ . '/vendor/autoload.php';`
at the beginning of the PHP file.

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

The 5.3.3 maintenance candidate retains the public 5.x API and incorporates
[ADR-015](docs/adr/ADR-015-compiled-services-are-built-in-place.md)'s compiled-boot work: in
the recorded instruction-count experiments, a 3,000-service graph boots
with 64% fewer instructions and the 50-decorator workload with 70% fewer.
These are workload-specific instruction counts, not general latency claims.
The current candidate is not a published release.

A request that boots the compiled container and builds 60 shared services takes 9.3 µs; the same graph takes 9.2 µs in Symfony, 32.5 µs in PHP-DI, 38.3 µs in Nette, 54.5 µs in Pimple and 286.6 µs in Laravel. A request to an application of 301 services takes 18.4 µs, and 20.9 µs in Symfony (PHP 8.4.28, OPcache, JIT off, 2-core VM). [benchmarks/competition](benchmarks/competition/README.md) has the other operations, the protocol and how to run it; compare columns, not runs. In a whole application under PHP-FPM, whose pipeline asks the container for its middlewares, it serves 3,261 requests per second, Symfony 3,564, Nette 3,350, PHP-DI 3,264 and Laravel 2,391: [benchmarks/application](benchmarks/application/README.md) says why, and gives latency and memory on PHP 8.4 and 8.5. `composer bench` compares the runtime and the compiled container ([SPEC-001 §11](docs/spec/SPEC-001-dependency-injection.md)). `composer perf-cachegrind` (kcode perf:cachegrind, where Valgrind is installed) counts the instructions of the same operations in [tools/quality/devkit-instructions.php](tools/quality/devkit-instructions.php) and fails when they grow more than 1% over the baseline committed in [tools/quality/devkit-instructions.json](tools/quality/devkit-instructions.json).

## Limits

- `lazy()` takes only instantiable user-defined classes: a factory or a pre-built instance cannot be lazy ([ADR-001](docs/adr/ADR-001-native-lazy-objects.md)).
- A lazy ghost initialises on the first access to its state: a method that reads no property runs on the uninitialised object ([ADR-001](docs/adr/ADR-001-native-lazy-objects.md)).
- The compiled container covers class bindings only: factories, pre-built objects, closure contextual bindings and `instance()` values stay runtime state ([ADR-002](docs/adr/ADR-002-compiled-container.md)). What is bound at run time takes the place of what was compiled, except a contextual binding, which has to exist when compiling.
- Fibers may share a container: a scope belongs to the Fiber that began it, and two of them may each run the constructor of a shared service that suspends, though both get the same object. A Swoole coroutine is not a Fiber: build the shared services before sharing the container ([ADR-013](docs/adr/ADR-013-direct-compiled-services-and-fibers.md)).
- There is no metrics port: observation is through events ([ADR-006](docs/adr/ADR-006-observability-events.md)).

## Errors

Every exception implements `Psr\Container\ContainerExceptionInterface`, `DependencyInjectionException` and one family of kariricode/contract, through the kariricode/exception base of that family. `$e->errorCode` is the `DiCode` case and `getCode()` its number; messages start with `[DI_31xx]` (ADR-009). Each named constructor states one rule and sets typed data — `$serviceId`, `$concrete`, `$decorator`, `$scope`, `$consumer`, `$path`, `$generatedLine`, `$chain` — that a handler reads instead of the message; the rules of each code are in [SPEC-001 §6](docs/spec/SPEC-001-dependency-injection.md) (ADR-010).

| Exception | Codes | Family | When |
|---|---|---|---|
| `NotFoundException` | 3110, 3114 | `NotFound` | the requested id is unknown or not instantiable |
| `ContainerException` | 3111–3113, 3115 | `ContainerFailure` | a bound entry cannot be built (3115: a dependency is missing) |
| `CircularDependencyException` | 3150 | `ContainerFailure` | a cycle; the message shows the chain |
| `ScopeException` | 3120–3121 | `ContainerFailure` | scope not active or already active |
| `BindingException` | 3100–3107 | `Configuration` | invalid, duplicate or missing registration; write after `freeze()` |
| `CompilationException` | 3130–3133 | `Configuration` | the graph cannot be compiled or written |
| `AttributeException` | 3160–3162 | `Configuration` | invalid attribute combinations |
| `IncompleteGraphException` | 3134 | `Configuration` | a graph to compile that nothing completes |
| `UnnamedMetadataException` | 3163 | `Configuration` | a discovery entry that names no class |
| `IncompleteDiscoveryException` | 3164 | `Configuration` | a scan that failed on some of its files |

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its published 5.3.2 quality record is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); it is historical evidence, not a verdict for the 5.3.3 maintenance candidate. Current candidate measurements and open controls are in [the maintenance record](docs/quality/QD-V4103-MAINTENANCE.md); earlier records stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | DI 3100–3169 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 42 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). The one type tagged `@internal` is implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Development

| Gate (Spec 4.8.1 §29.1) | Command | Budget |
|---|---|---|
| Tests (unit, integration, conformance) | `composer test` | all pass |
| Static analysis | `composer phpstan` · `composer psalm` | level max · level 1 |
| Coding standard | `composer cs-check` | PER-CS 3.0 |
| Complexity | `composer complexity` | §13 budgets; one accepted breach (ADR-008) |
| Mutation testing | `composer mutation` | MSI ≥ 80 |
| Security | `composer security` | audit of the runtime and toolchain locks, secret scan |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4; ADR-010) |

CI also runs `kcode spec:check` and `kcode docs:examples:run`, the checks of §29.1 that have no Composer script here; `composer perf-cachegrind` needs Valgrind, which CI does not install. The measured results of 5.1.0 are in [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md).

```bash
composer install     # the runtime, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer bench
```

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
