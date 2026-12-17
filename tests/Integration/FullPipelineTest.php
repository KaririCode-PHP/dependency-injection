<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\ApplicationProvider;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\InfrastructureProvider;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Providers → boot → resolve → scoped units of work → teardown.
 */
final class FullPipelineTest extends TestCase
{
    #[Test]
    public function applicationLifecycle(): void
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
