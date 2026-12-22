<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Attribute\Decorator;

#[Decorator(LoggerInterface::class)]
final class DecoratorWithoutInner {}
