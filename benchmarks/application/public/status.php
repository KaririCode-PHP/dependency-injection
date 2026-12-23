<?php

declare(strict_types=1);

/** What OPcache holds for this engine, in bytes: the container package with what it generated, and the application. */

$bytes = ['container' => 0, 'application' => 0];

foreach (opcache_get_status()['scripts'] ?? [] as $script) {
    $isContainer = preg_match('~/engines/[^/]+/(vendor/(?!composer/)|build/|engine\.php|definitions\.php|services\.php)~', $script['full_path']) === 1;
    $bytes[$isContainer ? 'container' : 'application'] += $script['memory_consumption'];
}

echo json_encode($bytes, JSON_THROW_ON_ERROR);
