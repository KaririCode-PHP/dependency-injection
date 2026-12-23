<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

/**
 * Tells whether building a class runs code of its own, which may do anything
 * to the container. A class without a constructor, or whose constructor only
 * keeps its parameters and literal values in properties, does not.
 *
 * Preconditions: the class is loaded. Without its source, or when in doubt,
 * the answer is that it does.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads the file of the class.
 *
 * Example:
 *
 *     $quiet = ! new ConstructorBody(new \ReflectionClass(Report::class))->runsCode();
 *
 * References: ADR-015.
 *
 * @since 5.3.0
 *
 * @internal Used by ServiceCode.
 */
final readonly class ConstructorBody
{
    /** @param \ReflectionClass<covariant object> $class */
    public function __construct(
        private \ReflectionClass $class,
    ) {}

    public function runsCode(): bool
    {
        $constructor = $this->class->getConstructor();

        if (! $constructor instanceof \ReflectionMethod) {
            return false;
        }

        $parameters = [];

        foreach ($constructor->getParameters() as $parameter) {
            $parameters['$' . $parameter->getName()] = (string) $parameter->getType();

            if ($parameter->isPromoted() && ! $this->property($constructor, $parameter->getName()) instanceof \ReflectionProperty) {
                return true;
            }
        }

        $body = $this->bodyOf($this->tokensOf($constructor));

        return null === $body || ! array_all(
            array_chunk($body, 6),
            fn(array $statement): bool => $this->onlyAssigns(statement: $statement, constructor: $constructor, parameters: $parameters),
        );
    }

    /**
     * @param list<string>          $statement
     * @param array<string, string> $parameters Name → type.
     */
    private function onlyAssigns(array $statement, \ReflectionMethod $constructor, array $parameters): bool
    {
        [$object, $arrow, $name, $equals, $value, $end] = array_pad(array: $statement, length: 6, value: '');
        $property = '$this->=;' === $object . $arrow . $equals . $end ? $this->property($constructor, $name) : null;

        if (! $property instanceof \ReflectionProperty) {
            return false;
        }

        if (! isset($parameters[$value])) {
            return 1 === preg_match('/\A(?:[0-9\'"].*|true|false|null)\z/is', $value);
        }

        // A property that holds text takes an object by calling its __toString().
        $type = (string) $property->getType();

        return $type === $parameters[$value] || 1 !== preg_match('/\bstring\b/', $type);
    }

    /** The property that the constructor assigns; null when a hook or __set() would run. */
    private function property(\ReflectionMethod $constructor, string $name): ?\ReflectionProperty
    {
        $declaring = $constructor->getDeclaringClass();

        if (! $declaring->hasProperty($name)) {
            return null;
        }

        $property = $this->class->hasProperty($name) ? $this->class->getProperty($name) : $declaring->getProperty($name);

        return $property->hasHooks() ? null : $property;
    }

    /** @return list<string> The code of the lines of the constructor, without spaces or comments. */
    private function tokensOf(\ReflectionMethod $constructor): array
    {
        $file = (string) $constructor->getFileName();
        $first = (int) $constructor->getStartLine();
        $lines = is_file($file) ? file($file) : false;
        $code = implode('', \array_slice(array: false === $lines ? [] : $lines, offset: $first - 1, length: (int) $constructor->getEndLine() - $first + 1));
        $tokens = array_filter(\PhpToken::tokenize('<?php ' . $code), static fn(\PhpToken $token): bool => ! $token->isIgnorable());

        return array_column($tokens, 'text');
    }

    /**
     * @param list<string> $tokens
     *
     * @return list<string>|null What the braces of the constructor hold; null when nothing says which are its own.
     */
    private function bodyOf(array $tokens): ?array
    {
        $names = array_keys(array_filter($tokens, static fn(string $token): bool => '__construct' === $token));

        // Two on the same lines are of two classes, and nothing says which is which.
        if (1 !== \count($names)) {
            return null;
        }

        $depth = 0;

        for ($position = $names[0] + 1; isset($tokens[$position]); $position++) {
            $depth += match ($tokens[$position]) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if (0 === $depth) {
                // Nothing that only assigns has a brace of its own.
                $body = \array_slice(array: $tokens, offset: $position + 2);
                $end = array_search(needle: '}', haystack: $body, strict: true);

                return false === $end ? null : \array_slice(array: $body, offset: 0, length: $end);
            }
        }

        return null;
    }
}
