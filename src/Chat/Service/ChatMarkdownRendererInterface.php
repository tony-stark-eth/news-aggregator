<?php

declare(strict_types=1);

namespace App\Chat\Service;

interface ChatMarkdownRendererInterface
{
    /**
     * The assistant's Markdown answer as safe HTML (raw HTML escaped, unsafe links dropped, no images).
     */
    public function render(string $markdown): string;
}
