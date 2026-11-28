<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixtures\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\Provider\ApplicationProvider;
use KaririCode\DependencyInjection\Tests\Fixtures\Provider\InfrastructureProvider;
use KaririCode\DependencyInjection\Tests\Fixtures\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixtures\SmtpMailer;
use PHPUnit\Framework\TestCase;

/**
 * Providers → boot → resolve → scoped units of work → teardown.
 */
final class FullPipelineTest extends TestCase
{
    public function testApplicationLifecycle(): void
    {
        $container = new Container();
        $container->addProvider(new InfrastructureProvider());
        $container->addProvider(new ApplicationProvider());
        $container->boot();

        $logger = $container->get(LoggerInterface::class);
        $mailer = $container->get(MailerInterface::class);

        self::assertInstanceOf(SmtpMailer::class, $mailer);
        self::assertSame($logger, $mailer->logger);

        $instances = [];

        foreach ([1, 2] as $request) {
            $container->beginScope('request');
            $instances[$request] = $container->get(SimpleService::class);
            self::assertSame($instances[$request], $container->get(SimpleService::class));
            $container->endScope('request');
        }

        self::assertNotSame($instances[1], $instances[2]);
        self::assertSame([], $container->scopes->activeScopes());
    }
}
