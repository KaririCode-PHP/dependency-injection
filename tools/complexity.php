<?php

declare(strict_types=1);

/*
 * Complexity budgets of Spec V4.3.3 §13 over src/, measured on the AST
 * (nikic/php-parser):
 *
 *   cyclomatic ≤ 10   1 + if, elseif, loops, catch, case, non-default match
 *                     arm, ternary and each &&, ||, and, or, xor (PHPMD rules)
 *   cognitive  ≤ 15   SonarSource "Cognitive Complexity" (Campbell, 2017):
 *                     +1 per if/elseif/else, loop, catch, switch/match,
 *                     ternary and boolean-operator sequence, plus the nesting
 *                     level for nesting structures; closures nest
 *   nesting    ≤ 3    control structures inside a method
 *   parameters ≤ 4    constructors of final readonly classes (data carriers)
 *                     and of attributes are exempt
 *   public methods ≤ 10 per class: reported only (soft budget)
 *
 * Breaches accepted in tools/complexity-baseline.json, with a reason, pass at
 * their recorded value; the baseline only shrinks (a stale entry fails).
 *
 * Usage: php tools/complexity.php
 */

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

const BUDGETS = ['cyclomatic' => 10, 'cognitive' => 15, 'nesting' => 3, 'parameters' => 4];
const SOFT_PUBLIC_METHODS = 10;

const BOOLEAN_OPERATORS = [
    Node\Expr\BinaryOp\BooleanAnd::class,
    Node\Expr\BinaryOp\BooleanOr::class,
    Node\Expr\BinaryOp\LogicalAnd::class,
    Node\Expr\BinaryOp\LogicalOr::class,
    Node\Expr\BinaryOp\LogicalXor::class,
];

function cyclomatic(Node\Stmt\ClassMethod $method): int
{
    $count = 1;

    foreach (new NodeFinder()->find($method->stmts ?? [], static fn(Node $node): bool => true) as $node) {
        $count += match (true) {
            $node instanceof Node\Stmt\If_,
            $node instanceof Node\Stmt\ElseIf_,
            $node instanceof Node\Stmt\For_,
            $node instanceof Node\Stmt\Foreach_,
            $node instanceof Node\Stmt\While_,
            $node instanceof Node\Stmt\Do_,
            $node instanceof Node\Stmt\Catch_,
            $node instanceof Node\Expr\Ternary => 1,
            $node instanceof Node\Stmt\Case_ => null === $node->cond ? 0 : 1,
            $node instanceof Node\MatchArm => null === $node->conds ? 0 : 1,
            \in_array($node::class, BOOLEAN_OPERATORS, true) => 1,
            default => 0,
        };
    }

    return $count;
}

/** Cognitive complexity of $node and its children at the given nesting level. */
function cognitive(Node $node, int $nesting, ?string $operator = null): int
{
    $own = 0;
    $children = [];

    if ($node instanceof Node\Stmt\If_) {
        $own = 1 + $nesting;
        $children = [[$node->cond, $nesting], ...array_map(static fn(Node $s): array => [$s, $nesting + 1], $node->stmts)];

        foreach ($node->elseifs as $elseif) {
            ++$own;
            $children[] = [$elseif->cond, $nesting];
            array_push($children, ...array_map(static fn(Node $s): array => [$s, $nesting + 1], $elseif->stmts));
        }

        if (null !== $node->else) {
            ++$own;
            array_push($children, ...array_map(static fn(Node $s): array => [$s, $nesting + 1], $node->else->stmts));
        }
    } elseif ($node instanceof Node\Stmt\For_ || $node instanceof Node\Stmt\Foreach_ || $node instanceof Node\Stmt\While_
        || $node instanceof Node\Stmt\Do_ || $node instanceof Node\Stmt\Switch_ || $node instanceof Node\Expr\Match_
        || $node instanceof Node\Expr\Ternary) {
        $own = 1 + $nesting;
        $children = array_map(static fn(Node $child): array => [$child, $nesting + 1], subNodes($node));
    } elseif ($node instanceof Node\Stmt\TryCatch) {
        $children = array_map(static fn(Node $s): array => [$s, $nesting], [...$node->stmts, ...($node->finally->stmts ?? [])]);

        foreach ($node->catches as $catch) {
            $own += 1 + $nesting;
            array_push($children, ...array_map(static fn(Node $s): array => [$s, $nesting + 1], $catch->stmts));
        }
    } elseif ($node instanceof Node\Expr\Closure || $node instanceof Node\Expr\ArrowFunction) {
        $children = array_map(static fn(Node $child): array => [$child, $nesting + 1], subNodes($node));
    } elseif (\in_array($node::class, BOOLEAN_OPERATORS, true)) {
        $own = $operator === $node::class ? 0 : 1;

        return $own + array_sum(array_map(static fn(Node $child): int => cognitive($child, $nesting, $node::class), subNodes($node)));
    } else {
        $children = array_map(static fn(Node $child): array => [$child, $nesting], subNodes($node));
    }

    return $own + array_sum(array_map(static fn(array $pair): int => cognitive($pair[0], $pair[1]), $children));
}

/** @return list<Node> */
function subNodes(Node $node): array
{
    $nodes = [];

    foreach ($node->getSubNodeNames() as $name) {
        $value = $node->{$name};

        foreach (\is_array($value) ? $value : [$value] as $item) {
            if ($item instanceof Node) {
                $nodes[] = $item;
            }
        }
    }

    return $nodes;
}

/** @param array<Node> $statements */
function nesting(array $statements, int $depth = 0): int
{
    $deepest = $depth;

    foreach ($statements as $statement) {
        $opens = $statement instanceof Node\Stmt\If_ || $statement instanceof Node\Stmt\For_
            || $statement instanceof Node\Stmt\Foreach_ || $statement instanceof Node\Stmt\While_
            || $statement instanceof Node\Stmt\Do_ || $statement instanceof Node\Stmt\Switch_
            || $statement instanceof Node\Stmt\TryCatch;
        $inner = [];

        foreach (subNodes($statement) as $child) {
            $inner = [...$inner, ...($child instanceof Node\Stmt ? [$child] : bodyOf($child))];
        }

        $deepest = max($deepest, nesting($inner, $opens ? $depth + 1 : $depth));
    }

    return $deepest;
}

/** @return list<Node\Stmt> statements held by an else/elseif/case/catch/finally node */
function bodyOf(Node $node): array
{
    $statements = property_exists($node, 'stmts') && \is_array($node->stmts) ? $node->stmts : [];

    return array_values(array_filter($statements, static fn(mixed $s): bool => $s instanceof Node\Stmt));
}

function parametersExempt(Node\Stmt\ClassLike $class, Node\Stmt\ClassMethod $method): bool
{
    if ('__construct' !== $method->name->toString() || ! $class instanceof Node\Stmt\Class_) {
        return false;
    }

    foreach ($class->attrGroups as $group) {
        foreach ($group->attrs as $attribute) {
            if ('Attribute' === $attribute->name->toString()) {
                return true;
            }
        }
    }

    return $class->isFinal() && $class->isReadonly();
}

$baselineFile = $root . '/tools/complexity-baseline.json';
/** @var array{accepted?: list<array{symbol: string, metric: string, value: int, reason: string}>} $baseline */
$baseline = is_file($baselineFile)
    ? json_decode((string) file_get_contents($baselineFile), true, 512, JSON_THROW_ON_ERROR)
    : ['accepted' => []];
$accepted = [];

foreach ($baseline['accepted'] ?? [] as $entry) {
    $accepted[$entry['symbol'] . ' ' . $entry['metric']] = $entry['value'];
}

$parser = new ParserFactory()->createForHostVersion();
$failures = [];
$soft = [];
$seen = [];
$methods = 0;

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    if (! $file instanceof SplFileInfo || 'php' !== $file->getExtension()) {
        continue;
    }

    $ast = new NodeTraverser(new NameResolver())->traverse($parser->parse((string) file_get_contents($file->getPathname())) ?? []);

    foreach (new NodeFinder()->findInstanceOf($ast, Node\Stmt\ClassLike::class) as $class) {
        $className = $class->namespacedName?->toString() ?? (string) $class->name;
        $public = 0;

        foreach ($class->getMethods() as $method) {
            ++$methods;
            $public += $method->isPublic() ? 1 : 0;
            $symbol = $className . '::' . $method->name->toString();
            $measured = [
                'cyclomatic' => cyclomatic($method),
                'cognitive' => array_sum(array_map(static fn(Node $s): int => cognitive($s, 0), $method->stmts ?? [])),
                'nesting' => nesting($method->stmts ?? []),
                'parameters' => parametersExempt($class, $method) ? 0 : \count($method->params),
            ];

            foreach ($measured as $metric => $value) {
                $key = $symbol . ' ' . $metric;
                $seen[$key] = $value;

                if ($value > BUDGETS[$metric] && ($accepted[$key] ?? null) !== $value) {
                    $failures[] = sprintf('%s: %s %d > %d', $symbol, $metric, $value, BUDGETS[$metric]);
                }
            }
        }

        if ($public > SOFT_PUBLIC_METHODS) {
            $soft[] = sprintf('soft: %s has %d public methods (> %d)', $className, $public, SOFT_PUBLIC_METHODS);
        }
    }
}

foreach ($accepted as $key => $value) {
    if (($seen[$key] ?? null) !== $value) {
        $failures[] = sprintf('stale baseline entry: %s (recorded %d, measured %s)', $key, $value, $seen[$key] ?? 'n/a');
    }
}

foreach ([...$soft, ...$failures] as $line) {
    fwrite(STDERR, $line . "\n");
}

fwrite(STDOUT, sprintf(
    "complexity: %d methods; cyclomatic ≤ %d, cognitive ≤ %d, nesting ≤ %d, parameters ≤ %d; %d baselined, %d soft, %d failures\n",
    $methods,
    BUDGETS['cyclomatic'],
    BUDGETS['cognitive'],
    BUDGETS['nesting'],
    BUDGETS['parameters'],
    \count($accepted),
    \count($soft),
    \count($failures),
));

exit([] === $failures ? 0 : 1);
