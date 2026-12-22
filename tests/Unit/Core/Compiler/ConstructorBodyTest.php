<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Compiler;

use KaririCode\DependencyInjection\Core\Compiler\ConstructorBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConstructorBodyTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function classes(): iterable
    {
        yield 'no constructor' => ['class %s {}', false];
        yield 'promoted parameters' => ['class %s { public function __construct(private int $a, public readonly ?string $b = null) {} }', false];
        yield 'an empty body on lines of its own' => ["class %s {\n    public function __construct(\n        private int \$a,\n    ) {\n        // Nothing.\n    }\n}", false];
        yield 'parentheses in what comes before the body' => ['class %s { #[\Deprecated(message: "(")] public function __construct(private array $a = [(1 + 2) * 3], private int $b = (4)) {} }', false];
        yield 'an inherited empty body' => ["class Parent%1\$s { public function __construct(private int \$a) {} }\nclass %1\$s extends Parent%1\$s {}", false];
        yield 'a body' => ['class %s { public function __construct(private int $a) { $this->a++; } }', true];
        yield 'a body that begins with an empty block' => ['class %s { public function __construct() { {} touch("x"); } }', true];
        yield 'an inherited body' => ["class Parent%1\$s { public function __construct() { touch('x'); } }\nclass %1\$s extends Parent%1\$s {}", true];
        yield 'a set hook on a promoted property' => ['class %s { public function __construct(public int $a { set => $value + 1; }) {} }', true];
        yield 'two constructors on one line' => ['class Other%1$s { public function __construct() {} } class %1$s { public function __construct() { touch("x"); } }', true];
    }

    #[DataProvider('classes')]
    #[Test]
    public function onlyCodeOfItsOwnCounts(string $code, bool $runsCode): void
    {
        $name = 'Body' . bin2hex(random_bytes(6));
        $path = sys_get_temp_dir() . "/{$name}.php";
        file_put_contents($path, "<?php\n\n" . \sprintf($code, $name) . "\n");
        require $path;

        self::assertTrue(class_exists($name, autoload: false));
        self::assertSame($runsCode, new ConstructorBody(new \ReflectionClass($name))->runsCode());

        unlink($path);
    }

    #[Test]
    public function aConstructorWithoutSourceIsTakenToRunCode(): void
    {
        self::assertTrue(new ConstructorBody(new \ReflectionClass(\ArrayObject::class))->runsCode());
    }
}
