<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/itests',
        __DIR__ . '/bench',
    ])
    ->notPath('itests/reports')
    ->notPath('itests/runner/metrics.php');

$config = new PhpCsFixer\Config();
$config
    ->setRules([
        '@Symfony' => true,
        'native_function_invocation' => [
            'include' => ['@all'],
        ],
        '@Symfony:risky' => false,
        'strict_param' => false,
        'void_return' => false,
    ])
    ->setRiskyAllowed(false)
    ->setFinder($finder);

return $config;