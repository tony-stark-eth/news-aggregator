<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'html_sanitizer' => [
            'sanitizers' => [
                'app.fulltext_sanitizer' => [
                    'allow_safe_elements' => true,
                    // Dropped with their content: a blocked element would keep its text, e.g. the code of a script
                    'drop_elements' => ['script', 'style', 'iframe', 'object', 'embed', 'form'],
                    // The input is Readability's article HTML, which passes the default of 20,000 bytes on
                    // long articles; the sanitizer would cut it off (#273)
                    'max_input_length' => 1_000_000,
                ],
            ],
        ],
    ]);
};
