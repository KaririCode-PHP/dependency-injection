<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

abstract class ServiceWithInheritedConstants
{
    public const string REGION = 'south';

    protected const int LEVEL = 3;
}
