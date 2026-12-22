<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

/**
 * Tells whether building a class runs code of its own, which may do anything
 * to the container. A class without a constructor, or whose constructor only
 * promotes its parameters, does not.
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

        foreach ($constructor->getParameters() as $parameter) {
            // The set hook of a promoted property runs when the parameter is assigned.
            if ($parameter->isPromoted() && $constructor->getDeclaringClass()->getProperty($parameter->getName())->hasHooks()) {
                return true;
            }
        }

        return ! $this->isEmpty($this->tokensOf($constructor));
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

    /** @param list<string> $tokens */
    private function isEmpty(array $tokens): bool
    {
        $names = array_keys(array_filter($tokens, static fn(string $token): bool => '__construct' === $token));

        // Two on the same lines are of two classes, and nothing says which is which.
        if (1 !== \count($names)) {
            return false;
        }

        $depth = 0;

        for ($position = $names[0] + 1; isset($tokens[$position]); $position++) {
            $depth += match ($tokens[$position]) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if (0 === $depth) {
                return ['{', '}'] === \array_slice(array: $tokens, offset: $position + 1, length: 2);
            }
        }

        return false;
    }
}
