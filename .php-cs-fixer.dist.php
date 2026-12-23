<?php

declare(strict_types=1);

/*
 * PER Coding Style 3.1, as pinned by Spec V4.3.3 E-045/E-046. PHP-CS-Fixer
 * ships the PER-CS 3.0 rule set, which already applies the 3.1 points the
 * Specification names: `fn(` without a space, a blank line after the
 * namespace declaration and no hard line limit.
 */

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/benchmarks'])
    ->exclude(['competition/vendor', 'application/build', 'application/packages'])
    ->notPath('~^application/engines/([^/]+/(vendor|build)|kariricode@[^/]+)/~');

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS3x0' => true,
        '@PER-CS3.0:risky' => true,
        '@PHP8x4Migration' => true,
        'declare_strict_types' => true,
        'no_unused_imports' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha', 'imports_order' => ['class', 'function', 'const']],
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__ . '/build/.php-cs-fixer.cache');
