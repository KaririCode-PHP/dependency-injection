<?php

declare(strict_types=1);

use Psr\Container\ContainerInterface;
use Shop\Catalog\CachedCatalog;
use Shop\Catalog\Catalog;
use Shop\Catalog\ProductHydrator;
use Shop\Catalog\SqlCatalog;
use Shop\Catalog\SqlStock;
use Shop\Catalog\Stock;
use Shop\Customer\Customers;
use Shop\Customer\SqlCustomers;
use Shop\Event\EventDispatcher;
use Shop\Event\Listener\CountSales;
use Shop\Event\Listener\ReserveStock;
use Shop\Event\Listener\SendConfirmation;
use Shop\Event\Listener\WriteAudit;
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

/** The same objects without a container package: what is left is the application. */
final class ByHand implements ContainerInterface
{
    /** @var array<string, object> */
    private array $built = [];

    public function has(string $id): bool
    {
        return true;
    }

    public function get(string $id): object
    {
        return $this->built[$id] ??= match ($id) {
            Settings::class => Settings::fromEnvironment(),
            Clock::class => new SystemClock(),
            Handler::class => new MemoryHandler(),
            Logger::class, 'logger.audit' => new LineLogger($this->get(Handler::class), $this->get(Clock::class)),
            PDO::class => Connection::open($this->get(Settings::class)),
            Database::class => new Database($this->get(PDO::class), $this->get(Logger::class)),
            Cache::class => new MemoryCache($this->get(Clock::class), $this->get(Settings::class)),
            Catalog::class => new CachedCatalog(new SqlCatalog($this->get(Database::class), new ProductHydrator()), $this->get(Cache::class)),
            Stock::class => new SqlStock($this->get(Database::class)),
            Customers::class => new SqlCustomers($this->get(Database::class)),
            Text\MoneyFormatter::class => new Text\MoneyFormatter($this->get(Settings::class)),
            Text\Translator::class => new Text\Translator($this->get(Settings::class)),
            Text\Json::class => new Text\Json(),
            Mailer::class => new LoggedMailer($this->get(Logger::class), $this->get(Settings::class)),
            Pricing\PriceRules::class => new Pricing\PriceRules(new Pricing\VolumeDiscount(), new Pricing\LoyaltyDiscount(), new Pricing\SeasonalDiscount($this->get(Clock::class))),
            Order\Orders::class => new Order\SqlOrders($this->get(Database::class), $this->get(Clock::class)),
            Router::class => new Router(new RouteTable()),
            Locator::class => new Locator($this),
            Pipeline::class => new Pipeline($this),
            Kernel::class => new Kernel($this->get(Pipeline::class), $this->get(Router::class), $this->get(Locator::class)),
            EventDispatcher::class => new EventDispatcher($this->get(Locator::class)),
            Middleware\Errors::class => new Middleware\Errors($this->get(Logger::class)),
            Middleware\RequestIds::class => new Middleware\RequestIds($this->get(Logger::class)),
            Middleware\SecurityHeaders::class => new Middleware\SecurityHeaders(),
            Middleware\Authentication::class => new Middleware\Authentication($this->get(Customers::class), $this->response()),
            Middleware\RateLimit::class => new Middleware\RateLimit($this->get(Cache::class), $this->get(Settings::class)),
            ReserveStock::class => new ReserveStock($this->get(Stock::class)),
            WriteAudit::class => new WriteAudit(new AuditTrail($this->get('logger.audit'), $this->get(Clock::class))),
            SendConfirmation::class => new SendConfirmation($this->get(Mailer::class), $this->get(Text\MoneyFormatter::class), $this->get(Text\Translator::class)),
            CountSales::class => new CountSales($this->get(Cache::class)),
            RequestContext::class => new RequestContext(),
            Order\Basket::class => new Order\Basket($this->get(Catalog::class), $this->get(Pricing\PriceRules::class), $this->get(RequestContext::class)),
            Order\Quotes::class => new Order\Quotes(
                $this->get(Order\Basket::class),
                new Pricing\TaxCalculator(new Pricing\TaxTable($this->get(Settings::class))),
                new Pricing\ShippingCalculator(new Pricing\TableShippingRates()),
                $this->get(RequestContext::class),
            ),
            Page\ShowProduct::class => new Page\ShowProduct($this->get(Catalog::class), $this->get(Stock::class), $this->get(Pricing\PriceRules::class), $this->response(), $this->get(RequestContext::class)),
            Page\ListProducts::class => new Page\ListProducts($this->get(Catalog::class), $this->get(Pricing\PriceRules::class), $this->get(Text\MoneyFormatter::class), $this->response(), $this->get(RequestContext::class)),
            Page\RequestQuote::class => new Page\RequestQuote($this->get(Order\Quotes::class), $this->validator(), $this->response()),
            Order\PlaceOrder::class => new Order\PlaceOrder(
                $this->get(Order\Quotes::class),
                $this->get(Order\Orders::class),
                $this->get(Database::class),
                $this->get(EventDispatcher::class),
                $this->validator(),
                $this->response(),
                $this->get(RequestContext::class),
            ),
        };
    }

    private function response(): ResponseBuilder
    {
        return new ResponseBuilder($this->get(Text\Json::class), $this->get(Text\MoneyFormatter::class), $this->get(Text\Translator::class));
    }

    private function validator(): Order\QuoteValidator
    {
        return new Order\QuoteValidator($this->get(Text\Json::class), $this->get(Text\Translator::class));
    }
}
