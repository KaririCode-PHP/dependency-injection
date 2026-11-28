<?php

declare(strict_types=1);

/*
 * CycloneDX 1.5 SBOM built from composer.lock (Spec V4.3.3 §32: one SBOM per
 * release). Runtime packages are "required", development tools "excluded".
 * The commit a package was installed from is recorded as a VCS external
 * reference, not as a hash: CycloneDX hashes describe the artifact itself.
 *
 * Usage: php tools/sbom.php [output.json]
 */

$root = dirname(__DIR__);
$lockFile = $root . '/composer.lock';

if (! is_file($lockFile)) {
    fwrite(STDERR, "sbom: composer.lock not found; commit the lock file first (Spec V4.3.3 §32)\n");
    exit(1);
}

/**
 * @var array{
 *     packages?: list<array{name?: string, version?: string, license?: list<string>, dist?: array{shasum?: string}, source?: array{url?: string, reference?: string}}>,
 *     packages-dev?: list<array{name?: string, version?: string, license?: list<string>, dist?: array{shasum?: string}, source?: array{url?: string, reference?: string}}>
 * } $lock
 */
$lock = json_decode((string) file_get_contents($lockFile), true, 512, JSON_THROW_ON_ERROR);
/** @var array{name: string} $manifest */
$manifest = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

/**
 * @param array{name?: string, version?: string, license?: list<string>, dist?: array{shasum?: string}, source?: array{url?: string, reference?: string}} $package
 *
 * @return array<string, mixed>
 */
function component(array $package, string $scope): array
{
    $name = $package['name'] ?? '';
    $version = ltrim($package['version'] ?? '', 'v');
    $entry = [
        'type' => 'library',
        'bom-ref' => "pkg:composer/{$name}@{$version}",
        'name' => $name,
        'version' => $version,
        'purl' => "pkg:composer/{$name}@{$version}",
        'scope' => $scope,
    ];

    $licenses = array_map(static fn(string $id): array => ['license' => ['id' => $id]], $package['license'] ?? []);

    if ([] !== $licenses) {
        $entry['licenses'] = $licenses;
    }

    $shasum = $package['dist']['shasum'] ?? '';

    if (\is_string($shasum) && 1 === preg_match('/^[0-9a-f]{40}$/', $shasum)) {
        $entry['hashes'] = [['alg' => 'SHA-1', 'content' => $shasum]];
    }

    $url = $package['source']['url'] ?? null;
    $reference = $package['source']['reference'] ?? null;

    if (\is_string($url) && \is_string($reference)) {
        $entry['externalReferences'] = [['type' => 'vcs', 'url' => $url, 'comment' => "commit {$reference}"]];
    }

    return $entry;
}

$bytes = random_bytes(16);
$bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40); // version 4
$bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80); // RFC 4122 variant
$hex = bin2hex($bytes);
$uuid = sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));

$bom = [
    'bomFormat' => 'CycloneDX',
    'specVersion' => '1.5',
    'serialNumber' => 'urn:uuid:' . $uuid,
    'version' => 1,
    'metadata' => [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'component' => ['type' => 'library', 'name' => $manifest['name'], 'version' => getenv('COMPOSER_ROOT_VERSION') ?: 'dev-main'],
        'tools' => ['components' => [['type' => 'application', 'name' => 'tools/sbom.php']]],
    ],
    'components' => [
        ...array_map(static fn(array $p): array => component($p, 'required'), $lock['packages'] ?? []),
        ...array_map(static fn(array $p): array => component($p, 'excluded'), $lock['packages-dev'] ?? []),
    ],
];

$output = $argv[1] ?? 'sbom.cdx.json';
file_put_contents($output, json_encode($bom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
fwrite(STDOUT, sprintf("sbom: %d components written to %s\n", \count($bom['components']), $output));
