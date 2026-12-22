<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Support;

use KaririCode\DependencyInjection\Exception\CircularDependencyException;

/** Writes down what is built, in order. An object is named by its class and by when it was first seen. */
final class Journal
{
    /** @var list<string> */
    public private(set) array $lines = [];

    /** @var \WeakMap<object, string> */
    private \WeakMap $names;

    private int $seen = 0;

    /** @var array<string, true> The classes whose constructors have acted. */
    private array $acted = [];

    /** Where the constructors of RandomGraph write. */
    private static ?self $open = null;

    /** @param array<string, array{string, \Closure(self): mixed, bool}> $acts Class → what its constructor does, in words and in code, and whether only once. */
    public function __construct(
        private readonly array $acts,
    ) {
        $this->names = new \WeakMap();
        self::$open = $this;
    }

    /** @param list<mixed> $arguments */
    public static function built(object $service, array $arguments): void
    {
        self::$open?->write($service, $arguments);
    }

    public function add(string $line): void
    {
        $this->lines[] = $line;
    }

    /** @return bool Whether it was a cycle. */
    public function failed(\Throwable $failure): bool
    {
        for ($cause = $failure; $cause instanceof \Throwable; $cause = $cause->getPrevious()) {
            $this->add('! ' . $cause::class . " {$cause->getMessage()}");

            if ($cause instanceof CircularDependencyException) {
                return true;
            }
        }

        return false;
    }

    public function name(mixed $value): string
    {
        if (! \is_object($value)) {
            return var_export($value, true);
        }

        if (isset($this->names[$value])) {
            return $this->names[$value];
        }

        $name = $this->names[$value] = basename(str_replace('\\', '/', $value::class)) . '#' . ++$this->seen;

        return $value instanceof Quiet && ! new \ReflectionClass($value)->isUninitializedLazyObject($value)
            ? $name . '{' . implode(', ', array_map($this->name(...), array_values(get_object_vars($value)))) . '}'
            : $name;
    }

    /** @param list<mixed> $arguments */
    private function write(object $service, array $arguments): void
    {
        $this->add($this->name($service) . '(' . implode(', ', array_map($this->name(...), $arguments)) . ')');
        [$what, $act, $once] = $this->acts[$service::class] ?? ['', null, true];

        if (null === $act || ($once && isset($this->acted[$service::class]))) {
            return;
        }

        $this->acted[$service::class] = true;
        $this->add("  {$what}");
        $act($this);
    }
}
