<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Conformance;

use KaririCode\DependencyInjection\Exception\DiCode;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DiCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-009).
 */
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function diCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(DiCode::class);

        self::assertSame('DI', $table->prefix);
        self::assertSame([3100, 3169], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/dependency-injection |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/dependency-injection');
        self::assertMatchesRegularExpression('/\A\| 3100–3169 \| DI \| kariricode\/dependency-injection \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'registration' => [3100, 3109],
            'resolution' => [3110, 3119],
            'scope lifecycle' => [3120, 3129],
            'compilation' => [3130, 3139],
            'circular dependencies' => [3150, 3159],
            'attribute discovery' => [3160, 3169],
        ];

        foreach (DiCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
