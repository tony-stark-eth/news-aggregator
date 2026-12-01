<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php84\Rector\Param\ExplicitNullableParamTypeRector;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/config',
        __DIR__ . '/public',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    // Rector 2.9 removed the SetList::PHP_84 constant (the set itself still exists) and
    // SetList::EARLY_RETURN (its remaining rules now ship in CODE_QUALITY).
    ->withSets([
        __DIR__ . '/vendor/rector/rector/config/set/php84.php',
        SetList::CODE_QUALITY,
        SetList::DEAD_CODE,
        SetList::TYPE_DECLARATION,
    ])
    ->withComposerBased(
        doctrine: true,
        phpunit: true,
        symfony: true,
    )
    ->withSkip([
        ExplicitNullableParamTypeRector::class,
    ]);
