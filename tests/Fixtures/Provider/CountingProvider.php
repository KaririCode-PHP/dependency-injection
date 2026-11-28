<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

final class CountingProvider implements ServiceProvider
{
    public int $registered = 0;
    public int $booted = 0;

    public function register(BindableContainer $container): void
    {
        ++$this->registered;
    }

    public function boot(): void
    {
        ++$this->booted;
    }
}
