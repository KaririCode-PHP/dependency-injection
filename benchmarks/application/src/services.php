<?php

declare(strict_types=1);

/**
 * The one description of the application from which every container is set up.
 *
 * "shared" is one object for the process, "request" one for each request and
 * "new" one for each service that needs it. "asked" are the ids that something
 * asks the container for; the others are only needed by another service.
 *
 * The four routes use the services written out here. The modules stand for the
 * rest of the application, which a request does not touch: 60 of them, with
 * four classes each.
 */

use Shop\Catalog\CachedCatalog;
use Shop\Catalog\Catalog;
use Shop\Catalog\ProductHydrator;
use Shop\Catalog\SqlCatalog;
use Shop\Catalog\SqlStock;
use Shop\Catalog\Stock;
use Shop\Customer\Customers;
use Shop\Customer\SqlCustomers;
use Shop\Event\EventDispatcher;
use Shop\Http\Kernel;
use Shop\Http\Locator;
use Shop\Http\Middleware;
use Shop\Http\Pipeline;
use Shop\Http\RequestContext;
use Shop\Http\ResponseBuilder;
use Shop\Http\Router;
use Shop\Http\RouteTable;
use Shop\Log\AuditTrail;
use Shop\Log\Handler;
use Shop\Log\LineLogger;
use Shop\Log\Logger;
use Shop\Log\MemoryHandler;
use Shop\Mail\LoggedMailer;
use Shop\Mail\Mailer;
use Shop\Order;
use Shop\Page;
use Shop\Pricing;
use Shop\Settings;
use Shop\Storage\Cache;
use Shop\Storage\Connection;
use Shop\Storage\Database;
use Shop\Storage\MemoryCache;
use Shop\Text;
use Shop\Time\Clock;
use Shop\Time\SystemClock;

$itself = static fn(string ...$classes): array => array_combine($classes, $classes);
$middlewares = [Middleware\Errors::class, Middleware\RequestIds::class, Middleware\SecurityHeaders::class, Middleware\Authentication::class, Middleware\RateLimit::class];
$controllers = [Page\ShowProduct::class, Page\ListProducts::class, Page\RequestQuote::class, Order\PlaceOrder::class];
$modules = ['shared' => [], 'request' => [], 'asked' => []];

for ($i = 0; $i < 60; $i++) {
    $modules['shared'] += $itself("Shop\\Module{$i}\\Repository", "Shop\\Module{$i}\\Service", "Shop\\Module{$i}\\Listener");
    $modules['request'] += $itself("Shop\\Module{$i}\\Controller");
    array_push($modules['asked'], "Shop\\Module{$i}\\Listener", "Shop\\Module{$i}\\Controller");
}

return [
    'shared' => [
        Clock::class => SystemClock::class,
        Handler::class => MemoryHandler::class,
        Logger::class => LineLogger::class,
        'logger.audit' => LineLogger::class,
        Cache::class => MemoryCache::class,
        Catalog::class => SqlCatalog::class,
        Stock::class => SqlStock::class,
        Customers::class => SqlCustomers::class,
        Pricing\ShippingRates::class => Pricing\TableShippingRates::class,
        Order\Orders::class => Order\SqlOrders::class,
        Mailer::class => LoggedMailer::class,
    ] + $itself(
        Database::class,
        AuditTrail::class,
        ProductHydrator::class,
        Pricing\VolumeDiscount::class,
        Pricing\LoyaltyDiscount::class,
        Pricing\SeasonalDiscount::class,
        Pricing\PriceRules::class,
        Pricing\TaxTable::class,
        Pricing\TaxCalculator::class,
        Pricing\ShippingCalculator::class,
        Text\MoneyFormatter::class,
        Text\Translator::class,
        Text\Json::class,
        RouteTable::class,
        Router::class,
        Locator::class,
        Pipeline::class,
        Kernel::class,
        EventDispatcher::class,
        ...$middlewares,
        ...EventDispatcher::LISTENERS,
    ) + $modules['shared'],
    'request' => $itself(RequestContext::class, Order\Basket::class, Order\Quotes::class, ...$controllers) + $modules['request'],
    'new' => $itself(ResponseBuilder::class, Order\QuoteValidator::class),
    'factories' => [Settings::class => [Settings::class, 'fromEnvironment'], PDO::class => [Connection::class, 'open']],
    'decorators' => [Catalog::class => CachedCatalog::class],
    'contextual' => [[AuditTrail::class, 'logger', Logger::class, 'logger.audit']],
    'asked' => [Kernel::class, Locator::class, RequestContext::class, ...$controllers, ...$middlewares, ...EventDispatcher::LISTENERS, ...$modules['asked']],
];
