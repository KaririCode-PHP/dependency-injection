<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Resolution;

use KaririCode\DependencyInjection\Attribute\Inject;

/**
 * Resolution metadata of one parameter, computed once per class or callable
 * so the resolution path does not repeat reflection calls.
 *
 * Preconditions: default values are read at use time, because PHP 8.1
 * `new` in initializers must produce a fresh object per call.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Inject;
 * use KaririCode\DependencyInjection\Core\Resolution\ParameterPlan;
 *
 * $function = new ReflectionFunction(
 *     static fn (#[Inject('app.currency')] string $code = 'BRL') => $code,
 * );
 *
 * $plan = ParameterPlan::of($function->getParameters()[0]);
 *
 * assert($plan->name === 'code' && $plan->injectId === 'app.currency');
 * assert($plan->optional && $plan->defaultValue() === 'BRL');
 * ```
 *
 * References: Spec V4.3.3 §5.2 (value object).
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ParameterPlan
{
    /**
     * @param string|null $classType Non-builtin named type (class or interface), if any.
     */
    private function __construct(
        public string $name,
        public ?string $injectId,
        public ?string $classType,
        public bool $variadic,
        public bool $optional,
        public bool $nullable,
        public \ReflectionParameter $reflection,
    ) {}

    public static function of(\ReflectionParameter $parameter): self
    {
        $inject = $parameter->getAttributes(Inject::class)[0] ?? null;

        return new self(
            name: $parameter->getName(),
            injectId: $inject?->newInstance()->id,
            classType: self::classTypeOf($parameter),
            variadic: $parameter->isVariadic(),
            optional: $parameter->isDefaultValueAvailable(),
            nullable: $parameter->allowsNull(),
            reflection: $parameter,
        );
    }

    public function defaultValue(): mixed
    {
        return $this->reflection->getDefaultValue();
    }

    private static function classTypeOf(\ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();

        if (! $type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        $name = $type->getName();

        // The longest of the relative names has six letters, and reflecting the declaring class costs more than the rest.
        return match (\strlen($name) > 6 ? null : strtolower($name)) {
            'self' => $parameter->getDeclaringClass()?->getName(),
            'parent' => ($parameter->getDeclaringClass()?->getParentClass() ?: null)?->getName(),
            default => $name,
        };
    }
}
