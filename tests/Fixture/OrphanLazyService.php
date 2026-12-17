<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Attribute\Lazy;

#[Lazy]
final class OrphanLazyService {}
