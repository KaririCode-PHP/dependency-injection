<?php

declare(strict_types=1);

/**
 * php verify.php: serves every request with every engine and compares, with
 * those wired by hand, the answers and the objects that gave them: their
 * classes, who holds whom and which of them are the same object. Only the
 * container may differ.
 */

use Psr\Container\ContainerInterface;
use Shop\Event\EventDispatcher;
use Shop\Http\Kernel;
use Shop\Http\Request;
use Shop\Http\RequestContext;
use Shop\Http\Router;
use Shop\Http\RouteTable;
use Shop\Order\PlaceOrder;

$root = dirname(__DIR__);

/** Refusals, which the measured requests do not have: what is wrong with the key, the body, the product or the path. */
const REFUSED = [
    ['GET', '/products/1', '', 'nobody', 'refused-0'],
    ['POST', '/quotes', '{"items":[]}', 'key-1', 'refused-1'],
    ['POST', '/orders', '{"items":[{"product":1,"quantity":500}]}', 'key-1', 'refused-2'],
    ['POST', '/quotes', '{"items":[{"product":9999,"quantity":1}]}', 'key-1', 'refused-3'],
    ['GET', '/products/9999', '', 'key-1', 'refused-4'],
    ['GET', '/nowhere', '', 'key-1', 'refused-5'],
];

/** The objects below this one, each told by its class and by the number it got when it was first met. */
function shape(mixed $value, SplObjectStorage $seen): mixed
{
    if (is_array($value)) {
        return array_filter(array_map(static fn(mixed $item): mixed => shape($item, $seen), $value));
    }

    if (! is_object($value)) {
        return null;
    }

    if ($value instanceof ContainerInterface) {
        return 'the container';
    }

    if ($seen->offsetExists($value)) {
        return '#' . $seen[$value];
    }

    $seen[$value] = count($seen) + 1;
    $below = [];

    foreach (str_starts_with($value::class, 'Shop\\') ? new ReflectionObject($value)->getProperties() : [] as $property) {
        $below[$property->getName()] = shape($property->getValue($value), $seen);
    }

    return ['#' . $seen[$value] . ' ' . $value::class => array_filter($below)];
}

/** @return list<array{string, mixed}> The answer to each request, and the objects. */
function serve(string $directory): array
{
    require $directory . '/vendor/autoload.php';
    $engine = require $directory . '/engine.php';
    $served = [];

    foreach ([...require __DIR__ . '/requests.php', ...REFUSED] as [$method, $uri, $body, $key, $id]) {
        $container = $engine->boot($directory . '/build');
        $kernel = $container->get(Kernel::class);
        [$path, $query] = explode('?', $uri) + [1 => ''];
        $request = new Request($method, $path, $query, $key, $body, $id);
        $response = $kernel->handle($request);
        $controller = new Router(new RouteTable())->match($request)[0] ?? null;
        $asked = [RequestContext::class, ...($controller === null ? [] : [$controller]), ...($controller === PlaceOrder::class ? EventDispatcher::LISTENERS : [])];
        $served[] = ["{$response->status} {$response->body}", shape([$kernel, ...array_map($container->get(...), $asked)], new SplObjectStorage())];
    }

    return $served;
}

if (isset($argv[1])) {
    echo json_encode(serve("{$root}/engines/{$argv[1]}"), JSON_THROW_ON_ERROR);
    exit;
}

$results = [];

foreach (array_map(basename(...), glob("{$root}/engines/*", GLOB_ONLYDIR)) as $engine) {
    $database = sys_get_temp_dir() . '/shop-verify-' . getmypid() . '.sqlite';
    copy("{$root}/build/shop.sqlite", $database);
    $process = proc_open([PHP_BINARY, __FILE__, $engine], [1 => ['pipe', 'w']], $pipes, null, ['SHOP_DATABASE' => $database] + getenv());
    $results[$engine] = json_decode((string) stream_get_contents($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
    proc_close($process) === 0 || exit("{$engine} failed.\n");
    array_map(unlink(...), glob($database . '*'));
}

$expected = $results['by-hand'];
$failed = false;

foreach ($results as $engine => $served) {
    $answers = count(array_filter($served, static fn(array $one, int $i): bool => $one[0] === $expected[$i][0], ARRAY_FILTER_USE_BOTH));
    $objects = count(array_filter($served, static fn(array $one, int $i): bool => $one[1] === $expected[$i][1], ARRAY_FILTER_USE_BOTH));
    printf("%-20s %d of %d answers and %d of %d object graphs are those wired by hand\n", $engine, $answers, count($expected), $objects, count($expected));
    $failed = $failed || $answers !== count($expected) || $objects !== count($expected);
}

exit($failed ? 1 : 0);
