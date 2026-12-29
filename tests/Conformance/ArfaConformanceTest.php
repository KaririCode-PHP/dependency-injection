<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Conformance;

use KaririCode\Exception\ErrorCode;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Conformance rules of KaririCode Spec V4.3.3 §29.2 and ARFA 1.3, checked on
 * every type under src/.
 */
final class ArfaConformanceTest extends TestCase
{
    private const string NAMESPACE_PREFIX = 'KaririCode\\DependencyInjection\\';

    private const array DOCBLOCK_CRITERIA = ['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example:', '@since'];

    private const array FORBIDDEN_METHODS = [
        'toArray', 'fromArray', 'jsonSerialize', '__get', '__set', '__call', '__callStatic', '__isset', '__unset',
        '__sleep', '__wakeup', '__serialize', '__unserialize', '__set_state', '__toString',
    ];

    /** @return array<string, array{string, class-string}> */
    public static function sourceTypes(): array
    {
        $root = \dirname(__DIR__, 2) . '/src/';
        $types = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! $file instanceof \SplFileInfo || 'php' !== $file->getExtension()) {
                continue;
            }

            $relative = substr($file->getPathname(), \strlen($root));
            /** @var class-string $class */
            $class = self::NAMESPACE_PREFIX . str_replace(['/', '.php'], ['\\', ''], $relative);
            $types[$relative] = [$file->getPathname(), $class];
        }

        ksort($types);

        return $types;
    }

    /** @param class-string $class */
    #[DataProvider('sourceTypes')]
    #[Test]
    public function fileHoldsOneStrictlyTypedSymbolAtItsPsr4Path(string $path, string $class): void
    {
        $source = (string) file_get_contents($path);

        self::assertStringContainsString("declare(strict_types=1);", $source);
        self::assertSame(1, preg_match_all('/^(?:final |abstract |readonly )*(?:class|interface|trait|enum) \w+/m', $source));
        self::assertTrue(class_exists($class) || interface_exists($class) || enum_exists($class), "{$class} is not autoloadable from {$path}");
    }

    /** @param class-string $class */
    #[DataProvider('sourceTypes')]
    #[Test]
    public function namingAndShape(string $path, string $class): void
    {
        $type = new \ReflectionClass($class);
        $short = $type->getShortName();

        self::assertDoesNotMatchRegularExpression('/(Interface|Manager|Helper|Util|Utils)$/', $short, 'vague or suffixed name (§16)');

        if (! $type->isInterface() && ! $type->isEnum() && ! $type->isTrait() && ! $type->isAbstract()) {
            self::assertTrue($type->isFinal(), "{$short} must be final (§6.1)");
        }

        self::assertSame([], array_values(array_filter($type->getProperties(), static fn(\ReflectionProperty $p): bool => $p->isStatic())), 'static properties (§12)');
        self::assertLessThanOrEqual(2, self::inheritanceDepth($type), 'inheritance depth (§29.2)');

        if (enum_exists($class)) {
            // The error-code table is the one backed enum: kariricode/exception's ErrorCode extends BackedEnum (ADR-009).
            self::assertSame($type->implementsInterface(ErrorCode::class), new \ReflectionEnum($class)->isBacked(), 'enums are pure (§10, E-003)');
        }
    }

    /** @param class-string $class */
    #[DataProvider('sourceTypes')]
    #[Test]
    public function methodsAvoidTheBannedForms(string $path, string $class): void
    {
        $this->addToAssertionCount(1);

        foreach (new \ReflectionClass($class)->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() !== $class) {
                continue;
            }

            self::assertNotContains($method->getName(), self::FORBIDDEN_METHODS, "{$class}::{$method->getName()} (§17)");

            $accessor = 1 === preg_match('/^(get|set)[A-Z]/', $method->getName()) && 0 === $method->getNumberOfParameters();
            self::assertFalse($method->isPublic() && $accessor, "{$class}::{$method->getName()} is a zero-argument accessor (§18)");
        }
    }

    /** @param class-string $class */
    #[DataProvider('sourceTypes')]
    #[Test]
    public function noPropertyHooks(string $path, string $class): void
    {
        $this->addToAssertionCount(1);

        foreach (new \ReflectionClass($class)->getProperties() as $property) {
            self::assertFalse($property->hasHooks(), "{$class}::\${$property->getName()} has hooks (E-040)");
        }
    }

    /** @param class-string $class */
    #[DataProvider('sourceTypes')]
    #[Test]
    public function typeDocblockStatesTheFiveCriteria(string $path, string $class): void
    {
        $docblock = (string) new \ReflectionClass($class)->getDocComment();

        foreach (self::DOCBLOCK_CRITERIA as $criterion) {
            self::assertStringContainsString($criterion, $docblock, "{$class} docblock lacks {$criterion} (§17, C1–C5)");
        }
    }

    #[DataProvider('sourceTypes')]
    #[Test]
    public function sectionMarkersAre72Characters(string $path, string $class): void
    {
        $this->addToAssertionCount(1);

        foreach (file($path) ?: [] as $number => $line) {
            if (1 === preg_match('/(\/\/ ──.*)$/u', rtrim($line), $match)) {
                self::assertSame(72, mb_strlen($match[1]), "{$path}:" . ($number + 1));
            }
        }
    }

    /** sprintf()-style calls take a format and its values, and a dynamic call cannot be named: both are exempt. */
    #[DataProvider('sourceTypes')]
    #[Test]
    public function callsWithThreeOrMoreArgumentsNameThem(string $path, string $class): void
    {
        $this->addToAssertionCount(1);
        $ast = new ParserFactory()->createForNewestSupportedVersion()->parse((string) file_get_contents($path)) ?? [];

        foreach (new NodeFinder()->findInstanceOf($ast, Node\Expr\CallLike::class) as $call) {
            if ($call->isFirstClassCallable() || \count($call->getArgs()) < 3 || self::isFormatCall($call)) {
                continue;
            }

            foreach ($call->getArgs() as $argument) {
                self::assertTrue(null !== $argument->name || $argument->unpack, "{$path}:{$call->getStartLine()} passes an unnamed argument (§30)");
            }
        }
    }

    #[DataProvider('sourceTypes')]
    #[Test]
    public function throwSitesUseNamedFactories(string $path, string $class): void
    {
        self::assertStringNotContainsString('throw new ', (string) file_get_contents($path), "{$class} (§8.4)");
    }

    #[Test]
    public function composerDeclaresTheConformance(): void
    {
        /** @var array{extra: array{kariricode: array{arfa: array{version: string, level: int}, asvs: array{version: string, level: int}, spec: string}}} $manifest */
        $manifest = json_decode((string) file_get_contents(\dirname(__DIR__, 2) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $kariricode = $manifest['extra']['kariricode'];

        self::assertSame(['version' => '1.3', 'level' => 1], $kariricode['arfa']);
        self::assertSame('5.0', $kariricode['asvs']['version']);
        self::assertContains($kariricode['asvs']['level'], [1, 2, 3]);
        self::assertSame('4.11.0', $kariricode['spec']);
    }

    #[Test]
    public function documentationReferencesResolve(): void
    {
        $root = \dirname(__DIR__, 2);
        $documents = [$root . '/README.md', ...(glob($root . '/docs/*/*.md') ?: []), ...(glob($root . '/docs/*.md') ?: [])];
        $missing = [];

        foreach ($documents as $document) {
            $missing = [...$missing, ...self::unresolvedReferences($root, $document)];
        }

        self::assertSame([], $missing);
    }

    /** @return list<string> the files and ADR numbers $document cites that do not exist */
    private static function unresolvedReferences(string $root, string $document): array
    {
        $text = (string) file_get_contents($document);
        $missing = [];
        preg_match_all('#(docs/(?:adr|spec|quality)/[A-Za-z0-9._-]+\.md)#', $text, $matches);

        foreach ($matches[1] as $reference) {
            if (! is_file($root . '/' . $reference)) {
                $missing[] = basename($document) . ' → ' . $reference;
            }
        }

        preg_match_all('/\bADR-(\d{3})\b/', $text, $adrs);

        foreach (array_unique($adrs[1]) as $number) {
            if ([] === (glob($root . "/docs/adr/ADR-{$number}-*.md") ?: [])) {
                $missing[] = basename($document) . " → ADR-{$number}";
            }
        }

        return $missing;
    }

    private static function isFormatCall(Node\Expr\CallLike $call): bool
    {
        return $call instanceof Node\Expr\FuncCall
            && (! $call->name instanceof Node\Name || \in_array(needle: $call->name->toLowerString(), haystack: ['sprintf', 'printf', 'vsprintf'], strict: true));
    }

    /** @param \ReflectionClass<object> $type */
    private static function inheritanceDepth(\ReflectionClass $type): int
    {
        $depth = 1;

        for ($parent = $type->getParentClass(); false !== $parent; $parent = $parent->getParentClass()) {
            if (str_starts_with($parent->getName(), self::NAMESPACE_PREFIX)) {
                ++$depth;
            }
        }

        return $depth;
    }
}
