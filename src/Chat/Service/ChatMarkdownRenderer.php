<?php

declare(strict_types=1);

namespace App\Chat\Service;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Renders chat answers (#339): CommonMark with raw HTML escaped and `javascript:`-style links dropped. Links open in
 * a new tab with `rel="noopener noreferrer"`; images become links, so an answer cannot load remote images.
 */
final readonly class ChatMarkdownRenderer implements ChatMarkdownRendererInterface
{
    private MarkdownConverter $converter;

    public function __construct()
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'external_link' => [
                'open_in_new_window' => true,
                'nofollow' => '',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new ExternalLinkExtension());
        $environment->addEventListener(DocumentParsedEvent::class, $this->imagesToLinks(...), 10);

        $this->converter = new MarkdownConverter($environment);
    }

    public function render(string $markdown): string
    {
        return trim($this->converter->convert($markdown)->getContent());
    }

    private function imagesToLinks(DocumentParsedEvent $event): void
    {
        foreach ($event->getDocument()->iterator() as $node) {
            if (! $node instanceof Image) {
                continue;
            }

            $link = new Link($node->getUrl(), null, $node->getTitle());
            foreach ($node->children() as $child) {
                $link->appendChild($child);
            }

            $node->replaceWith($link);
        }
    }
}
