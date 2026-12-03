<?php

declare(strict_types=1);

namespace App\Digest\Feed;

use App\Digest\Entity\DigestLog;
use App\Shared\Feed\AtomDocument;
use League\CommonMark\CommonMarkConverter;

/**
 * Generated digests as Atom 1.0 (`/feeds/digests.atom`, docs/todo/package-11-outgoing-feeds.md step 4): one entry
 * per digest, newest first, linking to its page in the app. The digest's Markdown becomes the entry's HTML content
 * (raw HTML in it escaped, unsafe links dropped, like `markdown_to_html` on the page); the titles of the articles it
 * covers form the summary.
 */
final readonly class DigestAtomFeedBuilder
{
    private CommonMarkConverter $markdown;

    public function __construct()
    {
        $this->markdown = new CommonMarkConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
    }

    /**
     * @param list<DigestLog>   $digests
     * @param array<int, string> $digestUrls each digest's page in the app, by digest id
     */
    public function build(array $digests, string $title, string $homePageUrl, string $feedUrl, \DateTimeImmutable $now, array $digestUrls): string
    {
        $times = array_map(static fn (DigestLog $digest): \DateTimeImmutable => $digest->getGeneratedAt(), $digests);
        $atom = AtomDocument::create($title, $homePageUrl, $feedUrl, $times === [] ? $now : max($times));
        foreach ($digests as $digest) {
            $this->entry($atom, $digest, $digestUrls[(int) $digest->getId()] ?? $homePageUrl);
        }

        return $atom->toXml();
    }

    private function entry(AtomDocument $atom, DigestLog $digest, string $url): void
    {
        $name = $digest->getDigestConfig()->getName();
        $entry = $atom->entry('digest', (int) $digest->getId());

        $atom->text($entry, 'title', \sprintf('%s, %s', $name, $digest->getGeneratedAt()->format('j M Y H:i')))->setAttribute('type', 'text');
        $atom->link($entry, 'alternate', $url);
        $atom->date($entry, 'published', $digest->getGeneratedAt());
        $atom->date($entry, 'updated', $digest->getGeneratedAt());
        $atom->text($atom->element($entry, 'author'), 'name', 'News Aggregator');
        $atom->text($entry, 'summary', $this->summary($digest))->setAttribute('type', 'text');
        $atom->text($entry, 'content', $this->markdown->convert($digest->getContent())->getContent())->setAttribute('type', 'html');

        $atom->extension($entry, 'digest', $name);
        $atom->extension($entry, 'article-count', (string) $digest->getArticleCount());
    }

    private function summary(DigestLog $digest): string
    {
        $titles = $digest->getArticleTitles() ?? [];
        $count = $digest->getArticleCount();
        $lead = \sprintf('%d %s', $count, $count === 1 ? 'article' : 'articles');

        return $titles === [] ? $lead . '.' : $lead . ': ' . implode('; ', $titles);
    }
}
