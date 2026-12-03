<?php

declare(strict_types=1);

namespace App\Notification\Feed;

use App\Notification\Entity\NotificationLog;
use App\Shared\Entity\Category;
use App\Shared\Feed\AtomDocument;

/**
 * Alert matches as Atom 1.0 (`/feeds/alerts.atom`, docs/todo/package-11-outgoing-feeds.md step 4): one entry per
 * match, newest first, titled "<rule>: <article>" and linking to the article. The summary is the AI's explanation
 * when the rule asked a model, else the article's summary; rule, urgency, match type and severity go into `na:`.
 * Every match is listed, whether or not a notifier delivered it.
 */
final class AlertAtomFeedBuilder
{
    /**
     * @param list<NotificationLog> $matches
     */
    public function build(array $matches, string $title, string $homePageUrl, string $feedUrl, \DateTimeImmutable $now): string
    {
        $times = array_map(static fn (NotificationLog $match): \DateTimeImmutable => $match->getSentAt(), $matches);
        $atom = AtomDocument::create($title, $homePageUrl, $feedUrl, $times === [] ? $now : max($times));
        foreach ($matches as $match) {
            $this->entry($atom, $match);
        }

        return $atom->toXml();
    }

    private function entry(AtomDocument $atom, NotificationLog $match): void
    {
        $rule = $match->getAlertRule();
        $article = $match->getArticle();
        $entry = $atom->entry('alert-match', (int) $match->getId());

        $atom->text($entry, 'title', \sprintf('%s: %s', $rule->getName(), $article->getTitle()))->setAttribute('type', 'text');
        $atom->link($entry, 'alternate', $article->getUrl());
        $atom->date($entry, 'published', $match->getSentAt());
        $atom->date($entry, 'updated', $match->getSentAt());
        $atom->text($atom->element($entry, 'author'), 'name', $article->getSource()->getName());
        $atom->text($entry, 'summary', $this->summary($match))->setAttribute('type', 'text');

        $category = $article->getCategory();
        if ($category instanceof Category) {
            $atom->category($entry, $category->getSlug(), $category->getName());
        }

        $atom->extension($entry, 'alert-rule', $rule->getName());
        $atom->extension($entry, 'urgency', $rule->getUrgency()->value);
        $atom->extension($entry, 'match-type', $match->getMatchType());
        $severity = $match->getAiSeverity();
        if ($severity !== null) {
            $atom->extension($entry, 'severity', (string) $severity);
        }

        $atom->extension($entry, 'source', $article->getSource()->getName());
    }

    private function summary(NotificationLog $match): string
    {
        foreach ([$match->getAiExplanation(), $match->getArticle()->getSummary()] as $text) {
            $text = trim($text ?? '');
            if ($text !== '') {
                return $text;
            }
        }

        return $match->getArticle()->getTitle();
    }
}
