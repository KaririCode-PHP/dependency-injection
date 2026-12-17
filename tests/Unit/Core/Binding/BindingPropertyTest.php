<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Binding;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixture\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Property-based check of Binding's invariants (Spec V4.3.3 §19.3): over
 * generated inputs, construction either throws the code an independent
 * oracle predicts or yields a binding whose invariants hold, also after
 * every transformation.
 */
final class BindingPropertyTest extends TestCase
{
    private const int RUNS_PER_SEED = 200;

    private const array CONCRETES = ['class', 'abstract', 'interface', 'alias', 'self', 'closure', 'object', 'empty'];

    /** @return array<string, array{int}> */
    public static function seeds(): array
    {
        return ['seed 1' => [1], 'seed 7' => [7], 'seed 42' => [42], 'seed 1337' => [1337], 'seed 2026' => [2026]];
    }

    #[DataProvider('seeds')]
    #[Test]
    public function constructionMatchesTheOracleAndInvariantsHold(int $seed): void
    {
        $random = new Randomizer(new Mt19937($seed));

        for ($run = 0; $run < self::RUNS_PER_SEED; ++$run) {
            $id = 0 === $random->getInt(0, 9) ? '' : 'svc.' . $random->getInt(1, 99);
            $concreteKind = self::CONCRETES[$random->getInt(0, \count(self::CONCRETES) - 1)];
            $scope = Scope::cases()[$random->getInt(0, 2)];
            $scopeName = [null, '', 'request'][$random->getInt(0, 2)];
            $lazy = 1 === $random->getInt(0, 1);
            $tags = array_map(static fn(int $i): string => ['a', 'b', 'c'][$i], array_map(static fn(): int => $random->getInt(0, 2), range(0, $random->getInt(0, 4))));
            $concrete = self::concrete($concreteKind, $id);
            $expected = self::oracle($id, $concreteKind, $scope, $scopeName, $lazy);
            $case = "seed {$seed} run {$run}: {$concreteKind}, {$scope->name}, " . var_export($scopeName, true) . ', lazy ' . var_export($lazy, true);

            try {
                $binding = new Binding($id, $concrete, $scope, $scopeName, $lazy, $tags);
            } catch (BindingException $rejected) {
                self::assertSame($expected, $rejected->getCode(), $case);

                continue;
            }

            self::assertInstanceOf(ConcreteKind::class, $expected, $case);
            self::assertSame($expected, $binding->kind, $case);
            self::assertInvariants($binding, $case);
            self::assertInvariants($binding->asSingleton(), $case);
            self::assertInvariants($binding->asTransient(), $case);
            self::assertInvariants($binding->asScoped('tenant'), $case);
            self::assertInvariants($binding->withTags('b', 'b', 'a'), $case);
        }
    }

    private static function assertInvariants(Binding $binding, string $case): void
    {
        self::assertNotSame('', $binding->id, $case);
        self::assertSame(array_values(array_unique($binding->tags)), $binding->tags, $case);
        self::assertSame(Scope::Scoped === $binding->scope, null !== $binding->scopeName && '' !== $binding->scopeName, $case);
        self::assertTrue(! $binding->lazy || ConcreteKind::ClassName === $binding->kind, $case);
    }

    /** Independent statement of the rules, in the order the constructor checks them. */
    private static function oracle(string $id, string $concreteKind, Scope $scope, ?string $scopeName, bool $lazy): int|ConcreteKind
    {
        if ('' === $id) {
            return 3101;
        }

        $kind = match ($concreteKind) {
            'class' => ConcreteKind::ClassName,
            'interface', 'alias' => ConcreteKind::Alias,
            'closure' => ConcreteKind::Factory,
            'object' => ConcreteKind::Instance,
            default => 3101, // abstract class, self-reference, empty string
        };

        if (3101 === $kind) {
            return 3101;
        }

        $scopeNameInvalid = Scope::Scoped === $scope
            ? null === $scopeName || '' === $scopeName // Scoped needs a name
            : null !== $scopeName;                     // the others never carry one, not even ''

        if ($scopeNameInvalid) {
            return 3105;
        }

        return $lazy && ConcreteKind::ClassName !== $kind ? 3101 : $kind;
    }

    private static function concrete(string $kind, string $id): object|string
    {
        return match ($kind) {
            'class' => SimpleService::class,
            'abstract' => AbstractService::class,
            'interface' => LoggerInterface::class,
            'alias' => 'other.id',
            'self' => '' === $id ? 'x' : $id,
            'closure' => static fn(): SimpleService => new SimpleService(),
            'object' => new SimpleService(),
            default => '',
        };
    }
}
