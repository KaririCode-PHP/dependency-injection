<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Scope;

use KaririCode\DependencyInjection\Core\Scope\ScopeRegistry;
use KaririCode\DependencyInjection\Exception\ScopeException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScopeRegistryTest extends TestCase
{
    private ScopeRegistry $scopes;

    protected function setUp(): void
    {
        $this->scopes = new ScopeRegistry();
    }

    #[Test]
    public function lifecycle(): void
    {
        $this->scopes->begin('request');
        $this->scopes->begin('tenant');

        self::assertTrue($this->scopes->isActive('request'));
        self::assertSame(['request', 'tenant'], $this->scopes->activeScopes());

        $this->scopes->end('request');
        self::assertFalse($this->scopes->isActive('request'));

        $this->scopes->clear();
        self::assertSame([], $this->scopes->activeScopes());
    }

    #[Test]
    public function beginTwiceAndEndInactiveAreRejected(): void
    {
        $this->scopes->begin('request');

        try {
            $this->scopes->begin('request');
            self::fail('Expected alreadyActive.');
        } catch (ScopeException $exception) {
            self::assertSame(3121, $exception->getCode());
        }

        $this->expectException(ScopeException::class);
        $this->expectExceptionCode(3120);

        $this->scopes->end('job');
    }

    #[Test]
    public function rememberCreatesOncePerScopeIncludingNull(): void
    {
        $this->scopes->begin('request');
        $calls = 0;
        $factory = static function () use (&$calls): ?\stdClass {
            ++$calls;

            return 1 === $calls ? null : new \stdClass();
        };

        self::assertNull($this->scopes->remember('request', 'value', $factory));
        self::assertNull($this->scopes->remember('request', 'value', $factory));
        self::assertSame(1, $calls);
        self::assertTrue($this->scopes->has('request', 'value'));
    }

    #[Test]
    public function endingAScopeReleasesItsInstances(): void
    {
        $this->scopes->begin('request');
        $first = $this->scopes->remember('request', 'ctx', static fn(): \stdClass => new \stdClass());
        $this->scopes->end('request');
        $this->scopes->begin('request');

        self::assertNull($this->scopes->find('request', 'ctx'));
        self::assertNotSame($first, $this->scopes->remember('request', 'ctx', static fn(): \stdClass => new \stdClass()));
    }

    #[Test]
    public function forgetDropsAnIdFromEveryScope(): void
    {
        $this->scopes->begin('a');
        $this->scopes->begin('b');
        $this->scopes->remember('a', 'svc', static fn(): \stdClass => new \stdClass());
        $this->scopes->remember('b', 'svc', static fn(): \stdClass => new \stdClass());

        $this->scopes->forget('svc');

        self::assertFalse($this->scopes->has('a', 'svc'));
        self::assertFalse($this->scopes->has('b', 'svc'));
    }

    #[Test]
    public function forgettingBeforeTheFirstScopeDoesNotAffectLaterInstances(): void
    {
        $this->scopes->forget('svc');
        $this->scopes->begin('request');
        $value = $this->scopes->remember('request', 'svc', static fn(): \stdClass => new \stdClass());

        self::assertSame($value, $this->scopes->find('request', 'svc'));
        $this->scopes->forget('svc');
        self::assertFalse($this->scopes->has('request', 'svc'));
    }

    #[Test]
    public function forgettingAfterEndRejectsAnInFlightFactoryWhenTheScopeReopens(): void
    {
        $this->scopes->begin('request');
        $old = new \stdClass();
        $fiber = new \Fiber(fn(): mixed => $this->scopes->remember(
            'request',
            'svc',
            static function () use ($old): \stdClass {
                \Fiber::suspend();

                return $old;
            },
        ));
        $fiber->start();
        $this->scopes->end('request');
        $this->scopes->forget('svc');
        $this->scopes->begin('request');
        $fiber->resume();

        self::assertSame($old, $fiber->getReturn());
        self::assertFalse($this->scopes->has('request', 'svc'));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function accessToInactiveScopeIsRejected(): void
    {
        $this->expectException(ScopeException::class);
        $this->expectExceptionCode(3120);

        $this->scopes->remember('request', 'svc', static fn(): \stdClass => new \stdClass());
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function readingFromAnInactiveScopeFails(): void
    {
        $this->expectException(ScopeException::class);
        $this->expectExceptionCode(3120);

        new ScopeRegistry()->find('request', 'anything');
    }
}
