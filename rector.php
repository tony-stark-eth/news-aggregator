<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php84\Rector\Param\ExplicitNullableParamTypeRector;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/config',
        __DIR__ . '/public',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withPhpSets(php85: true)
    // Rector 2.9 removed SetList::EARLY_RETURN (its remaining rules now ship in CODE_QUALITY).
    ->withSets([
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
        // Doctrine entities keep their mapped fields as declared properties: promoting some of
        // them into the constructor splits the mapping between constructor and class body.
        ClassPropertyAssignToConstructorPromotionRector::class => [
            __DIR__ . '/src/*/Entity/*',
        ],
    ]);
