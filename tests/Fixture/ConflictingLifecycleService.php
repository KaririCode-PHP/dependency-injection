<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\DependencyInjection\Attribute\Transient;

#[Singleton]
#[Transient]
final class ConflictingLifecycleService {}
