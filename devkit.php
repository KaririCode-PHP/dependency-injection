<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-008). Versions are exact, so
// every run uses the toolchain the gates were last verified with (§32).
// PHPUnit 12 is the line this package was reviewed on; Infection 0.29.14 is
// on the line kcode suggests (^0.29), as in kariricode/property-inspector.
return [
    // Specification 4.8.1 §13.4: the README's performance figures rest on
    // these workloads; kcode perf:cachegrind gates their instructions, with
    // OPcache and with JIT, against the baseline (ADR-010, ADR-013).
    'performance' => [
        'benchmarks' => [
            'dependency-injection' => ['script' => 'tools/quality/devkit-instructions.php'],
            'compiled-container' => ['script' => 'tools/quality/devkit-instructions-compiled.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '12.5.37',
        'phpstan' => '2.3.7',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.29.14',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
