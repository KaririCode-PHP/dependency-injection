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
        yield 'a body that keeps its parameters' => ['class %s { private int $a; protected $b; public ?string $c; public function __construct(int $a, \Stringable $b, ?string $c) { $this->a = $a; $this->b = $b; $this->c = $c; } }', false];
        yield 'a body that keeps literal values' => ['class %s { private $a; private $b; private $c; private $d; public function __construct() { $this->a = 1.5; $this->b = "x; }"; $this->c = \'}\'; $this->d = NULL; } }', false];
        yield 'an inherited body that keeps its parameters' => ["class Parent%1\$s { private \$a; public function __construct(int \$a) { \$this->a = \$a; } }\nclass %1\$s extends Parent%1\$s {}", false];
        yield 'an object kept as another type' => ['class %s { private object $a; public function __construct(\Stringable $a) { $this->a = $a; } }', false];
        yield 'an object kept as text' => ['class %s { private string $a; public function __construct(\Stringable $a) { $this->a = $a; } }', true];
        yield 'a set hook on a property that is assigned' => ['class %s { public int $a { set => $value + 1; } public function __construct(int $a) { $this->a = $a; } }', true];
        yield 'a set hook of the class on a property of its parent' => ["class Parent%1\$s { public int \$a; public function __construct(int \$a) { \$this->a = \$a; } }\nclass %1\$s extends Parent%1\$s { public int \$a { set => \$value + 1; } }", true];
        yield 'a set hook of the class on a parameter its parent promotes' => ["class Parent%1\$s { public function __construct(public int \$a) {} }\nclass %1\$s extends Parent%1\$s { public int \$a { set => \$value + 1; } }", true];
        yield 'a property that is not declared' => ['class %s { public function __construct(int $a) { $this->a = $a; } public function __set(string $name, mixed $value): void {} }', true];
        yield 'a value from a call' => ['class %s { private $a; public function __construct() { $this->a = time(); } }', true];
        yield 'a constant' => ['class %s { private $a; public function __construct() { $this->a = PHP_EOL; } }', true];
        yield 'an assignment and something else' => ['class %s { private $a; public function __construct(int $a) { $this->a = $a; touch("x"); } }', true];
        yield 'something else and an assignment' => ['class %s { private $a; public function __construct(int $a) { if ($a) { touch("x"); } $this->a = $a; } }', true];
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
