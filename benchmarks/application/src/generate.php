<?php

declare(strict_types=1);

/** Writes what is the same for every engine: the classes of the modules, the table of services and the database. */

$build = dirname(__DIR__) . '/build';
spl_autoload_register(static fn(string $class) => require dirname(__DIR__) . '/app/' . strtr(substr($class, 5), '\\', '/') . '.php');
is_dir($build) || mkdir($build);

for ($i = 0; $i < 60; $i++) {
    $classes = [
        'Repository' => ['Shop\\Storage\\Database $database'],
        'Service' => ['Repository $repository', 'Shop\\Storage\\Cache $cache', 'Shop\\Log\\Logger $logger'],
        'Listener' => ['Service $service', 'Shop\\Mail\\Mailer $mailer'],
        'Controller' => ['Service $service', 'Shop\\Http\\ResponseBuilder $response', 'Shop\\Http\\RequestContext $context'],
    ];
    is_dir("{$build}/modules/Module{$i}") || mkdir("{$build}/modules/Module{$i}", recursive: true);

    foreach ($classes as $class => $parameters) {
        $list = implode('', array_map(static fn(string $parameter): string => "\n        private " . (str_starts_with($parameter, 'Shop') ? '\\' : '') . "{$parameter},", $parameters));
        file_put_contents("{$build}/modules/Module{$i}/{$class}.php", "<?php\n\ndeclare(strict_types=1);\n\nnamespace Shop\\Module{$i};\n\nfinal readonly class {$class}\n{\n    public function __construct({$list}\n    ) {}\n}\n");
    }
}

file_exists("{$build}/shop.sqlite") && unlink("{$build}/shop.sqlite");
$pdo = new PDO("sqlite:{$build}/shop.sqlite", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA journal_mode = WAL');
$pdo->exec(<<<'SQL'
    CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT NOT NULL, category TEXT NOT NULL, cents INTEGER NOT NULL, grams INTEGER NOT NULL);
    CREATE INDEX products_category ON products (category, name);
    CREATE TABLE stock (product_id INTEGER PRIMARY KEY REFERENCES products, quantity INTEGER NOT NULL);
    CREATE TABLE customers (id INTEGER PRIMARY KEY, api_key TEXT NOT NULL UNIQUE, name TEXT NOT NULL, state TEXT NOT NULL, orders INTEGER NOT NULL);
    CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL REFERENCES customers, total INTEGER NOT NULL, placed_at INTEGER NOT NULL);
    CREATE TABLE order_lines (order_id INTEGER NOT NULL REFERENCES orders, product_id INTEGER NOT NULL REFERENCES products, quantity INTEGER NOT NULL, cents INTEGER NOT NULL);
    SQL);
$pdo->beginTransaction();
$product = $pdo->prepare('INSERT INTO products VALUES (?, ?, ?, ?, ?)');
$stock = $pdo->prepare('INSERT INTO stock VALUES (?, ?)');
$customer = $pdo->prepare('INSERT INTO customers VALUES (?, ?, ?, ?, ?)');

for ($id = 1; $id <= 2000; $id++) {
    $product->execute([$id, "Produto {$id}", 'categoria-' . $id % 40, 990 + $id * 37 % 50_000, 100 + $id * 13 % 4_000]);
    $stock->execute([$id, $id % 17 === 0 ? 0 : 1_000_000]);
}

for ($id = 1; $id <= 500; $id++) {
    $customer->execute([$id, "key-{$id}", "Cliente {$id}", ['CE', 'SP', 'RJ', 'PE', 'BA'][$id % 5], $id % 30]);
}

$pdo->commit();
file_put_contents("{$build}/services.php", "<?php\n\nreturn " . var_export(require __DIR__ . '/services.php', true) . ";\n");
