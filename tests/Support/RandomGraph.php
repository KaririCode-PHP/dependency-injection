<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Support;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Provider\DeferredProvider;
use Psr\Container\ContainerInterface;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Services drawn from a seed: their classes, how they are bound, what some of
 * their constructors do to the container, and what is asked of it. The same
 * seed gives the same graph everywhere.
 *
 * A given service comes from a factory that asks the container for what its
 * class needs, and a dependency may be chosen by a closure; both are
 * registered at run time, compiled or not.
 *
 * A shared service is given none that ends with the request, nor one that holds
 * it: the compiler refuses such a graph.
 *
 * @phpstan-type Service array{index: int, id: string, class: string, scope: string, contract: bool, number: string|null, ends: bool}
 */
final class RandomGraph
{
    private readonly Randomizer $random;
    private readonly string $namespace;

    /** @var list<Service> */
    private array $services = [];

    /** @var list<\Closure(Container): mixed> */
    private array $bindings = [];

    /** @var list<\Closure(Container): mixed> */
    private array $factories = [];

    /** @var array<string, array{string, \Closure(Container, Journal): mixed, bool}> Class → what its constructor does, and whether only once. */
    private array $acts = [];

    /** @var list<array{string, \Closure(Container): mixed}> */
    private array $steps = [];

    public function __construct(int $seed)
    {
        $this->random = new Randomizer(new Xoshiro256StarStar($seed));
        $this->namespace = __NAMESPACE__ . "\\Seed{$seed}";
        $code = "<?php\nnamespace {$this->namespace};\nuse KaririCode\\DependencyInjection\\Attribute\\Inject;\nuse " . Journal::class . ";\nuse " . Quiet::class . ";\n";

        for ($index = 0, $count = $this->between(4, 16); $index < $count; $index++) {
            $code .= $this->service($index);
        }

        array_map($this->bind(...), $this->services);

        for ($left = $this->between(2, 8); $left > 0; $left--) {
            $this->act($this->any(), $this->any());
        }

        for ($left = $this->between(2, 6); $left > 0; $left--) {
            $this->step($this->any());
        }

        $path = sys_get_temp_dir() . '/' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($path, $code);
        require $path;
        unlink($path);
    }

    public function register(Container $container): Container
    {
        foreach ($this->bindings as $binding) {
            $binding($container);
        }

        return $this->give($container);
    }

    /** Registers what a compiled container does not have. */
    public function give(Container $container): Container
    {
        foreach ($this->factories as $factory) {
            $factory($container);
        }

        return $container;
    }

    /** @return list<string> What was built, in order, and what each step gave; it ends at a cycle. */
    public function story(Container $container): array
    {
        $journal = new Journal(array_map(
            static fn(array $act): array => [$act[0], static fn(Journal $journal): mixed => $act[1]($container, $journal), $act[2]],
            $this->acts,
        ));
        $container->beginScope('request');

        foreach ($this->steps as [$what, $step]) {
            $journal->add($what);

            try {
                $journal->add('= ' . $journal->name($step($container)));
            } catch (\Throwable $failure) {
                if ($journal->failed($failure)) {
                    break;
                }
            }
        }

        return $journal->lines;
    }

    // ── Drawing ──────────────────────────────────────────────────────────

    private function between(int $least, int $most): int
    {
        return $this->random->getInt($least, $most);
    }

    private function oneIn(int $times): bool
    {
        return 1 === $this->between(1, $times);
    }

    /** @return Service */
    private function any(): array
    {
        return $this->services[$this->between(0, \count($this->services) - 1)];
    }

    /** The code of a service, of what may take its place (R) and of its decorator (D). */
    private function service(int $index): string
    {
        $scope = ['shared', 'shared', 'shared', 'shared', 'shared', 'new', 'new', 'unbound', 'scoped', 'lazy', 'given'][$this->between(0, 10)];
        $contract = 'unbound' !== $scope && 'given' !== $scope && $this->oneIn(4);
        [$needs, $parameters, $ends] = $this->needs($index, $scope);

        if ('given' !== $scope && $this->oneIn(10)) {
            $parameters['$missing'] = '?Absent';
        }

        $this->atRunTime($index, $scope, $needs);
        $names = implode(', ', array_keys($parameters));

        if ('given' !== $scope && $this->oneIn(4)) {
            $parameters['$container'] = '\\' . Container::class;
        }

        [$promotes, $marked, $body] = $this->oneIn(3) ? ['public ', ', Quiet', ''] : ['', '', "Journal::built(\$this, [{$names}]);"];
        $list = implode(', ', array_map(
            static fn(string $type, string $name): string => preg_replace('/^(#\[.*\] )?/', '$1' . $promotes, $type) . " {$name}",
            $parameters,
            array_keys($parameters),
        ));
        $this->services[] = [
            'index' => $index,
            'id' => "{$this->namespace}\\" . ($contract ? 'I' : 'N') . $index,
            'class' => "{$this->namespace}\\N{$index}",
            'scope' => $scope,
            'contract' => $contract,
            'number' => 'unbound' !== $scope && 'given' !== $scope && $this->oneIn(10) ? (string) (100 + $index) : null,
            'ends' => $ends,
        ];

        return "interface I{$index} {}\n"
            . "class N{$index} implements I{$index}{$marked} { public function __construct({$list}) { {$body} } }\n"
            . "class R{$index} extends N{$index} { public function __construct() { Journal::built(\$this, []); } }\n"
            . "class D{$index} implements I{$index} { public function __construct(I{$index} \$inner) { Journal::built(\$this, [\$inner]); } }\n";
    }

    /** @return array{list<string>, array<string, string>, bool} What a service needs, the parameters for it, and whether the service ends with the request. */
    private function needs(int $index, string $scope): array
    {
        $needs = [];
        $parameters = [];
        $ends = 'scoped' === $scope;

        for ($left = $this->between(0, min(4, $index)); $left > 0; $left--) {
            $dependency = $this->services[$this->oneIn(4) ? $this->between(0, $index - 1) : $this->between(max(0, $index - 4), $index - 1)];
            $parameter = match (true) {
                'given' === $scope => "\\{$dependency['id']}",
                null !== $dependency['number'] && $this->oneIn(2) => "#[Inject('{$dependency['number']}')] object",
                $this->oneIn(8) => "?\\{$dependency['id']}",
                default => "\\{$dependency['id']}",
            };

            if ($dependency['ends'] && ('shared' === $scope || 'lazy' === $scope)) {
                continue;
            }

            $needs[] = $dependency['id'];
            $parameters['$d' . $left] = $parameter;
            // What a factory asks for is not seen.
            $ends = $ends || ($dependency['ends'] && 'given' !== $scope);
        }

        return [$needs, $parameters, $ends];
    }

    /** @param Service $service */
    private function bind(array $service): void
    {
        ['id' => $id, 'class' => $class, 'scope' => $scope, 'index' => $index, 'number' => $number] = $service;

        if ('unbound' === $scope || 'given' === $scope) {
            return;
        }

        $target = $service['contract'] && 'lazy' !== $scope && $this->oneIn(3) ? $class : $id;
        $this->bindings[] = static fn(Container $c) => match ($scope) {
            'shared' => $c->singleton($target, $class),
            'scoped' => $c->scoped($target, $class),
            'lazy' => $c->lazy($target, $class),
            default => $c->bind($target, $class),
        };

        if ($target !== $id) {
            $this->bindings[] = static fn(Container $c) => $c->bind($id, $target);
        }

        if (null !== $number) {
            $this->bindings[] = static fn(Container $c) => $c->bind($number, $id);
        }

        if ($service['contract'] && 'lazy' !== $scope && $this->oneIn(4)) {
            $this->bindings[] = fn(Container $c) => $c->decorate($id, "{$this->namespace}\\D{$index}");
        }
    }

    /**
     * What a constructor does.
     *
     * @param Service $actor
     * @param Service $target
     */
    private function act(array $actor, array $target): void
    {
        $id = $target['id'];
        $give = fn(Container $c) => $c->instance($id, $this->other($target));

        // A decorator acts as well.
        $class = $actor['contract'] && $this->oneIn(4) ? "{$this->namespace}\\D{$actor['index']}" : $actor['class'];

        $this->acts[$class] = match ($this->between(0, 6)) {
            0, 1 => ["gives {$id}", $give, ! $this->oneIn(4)],
            2 => \in_array($target['scope'], ['unbound', 'lazy', 'given'], true)
                ? ["gives {$id}", $give, true]
                : ["replaces {$id}", fn(Container $c) => $c->replace($id, "{$this->namespace}\\R{$target['index']}"), true],
            3 => ! $target['contract'] || 'lazy' === $target['scope']
                ? ['does nothing', static fn() => null, true]
                : ["decorates {$id}", fn(Container $c) => $c->decorate($id, "{$this->namespace}\\D{$target['index']}"), true],
            4 => ["asks for {$id}", static fn(Container $c, Journal $j) => $j->add('  ' . $j->name($c->get($id))), $this->oneIn(2)],
            5 => ['fails', static fn() => throw new \LogicException('on purpose'), $this->oneIn(2)],
            default => ["defers {$id}", static fn(Container $c) => $c->addProvider(self::provider($id, $give)), true],
        };
    }

    /** @param Service $target */
    private function step(array $target): void
    {
        $id = $target['number'] ?? $target['id'];

        $this->steps[] = match ($this->between(0, 9)) {
            0 => ["give {$target['id']}", fn(Container $c) => $c->instance($target['id'], $this->other($target))],
            1 => ['next request', self::nextRequest(...)],
            default => ["get {$id}", static fn(Container $c) => $c->get($id)],
        };
    }

    private static function nextRequest(Container $container): void
    {
        $container->endScope('request');
        $container->beginScope('request');
    }

    /**
     * What a service has that no compiled container knows: its factory, or a closure that chooses its first dependency.
     *
     * @param list<string> $needs
     */
    private function atRunTime(int $index, string $scope, array $needs): void
    {
        $class = "{$this->namespace}\\N{$index}";

        if ('given' === $scope) {
            $shared = ! $this->oneIn(3);
            $this->factories[] = fn(Container $c) => $c->bind($class, $this->factory($index, $needs), $shared);
        } elseif ('unbound' !== $scope && [] !== $needs && $this->oneIn(6)) {
            $this->factories[] = static fn(Container $c) => $c->when($class)->needs($needs[0])->give(static fn(ContainerInterface $c): mixed => $c->get($needs[0]));
        }
    }

    /**
     * @param list<string> $needs
     *
     * @return \Closure(Container): object
     */
    private function factory(int $index, array $needs): \Closure
    {
        $class = "{$this->namespace}\\N{$index}";

        return static fn(Container $c): object => new $class(...array_map($c->get(...), $needs));
    }

    /** @param Service $target */
    private function other(array $target): object
    {
        $class = "{$this->namespace}\\R{$target['index']}";

        return new $class();
    }

    /** @param \Closure(Container): mixed $give */
    private static function provider(string $id, \Closure $give): DeferredProvider
    {
        return new class ($id, $give) implements DeferredProvider {
            /** @param \Closure(Container): mixed $give */
            public function __construct(
                private readonly string $id,
                private readonly \Closure $give,
            ) {}

            #[\Override]
            public function provides(): array
            {
                return [$this->id];
            }

            #[\Override]
            public function register(BindableContainer $container): void
            {
                if ($container instanceof Container) {
                    ($this->give)($container);
                }
            }

            #[\Override]
            public function boot(): void {}
        };
    }
}
