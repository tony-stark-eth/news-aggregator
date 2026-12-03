<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Panther\PantherTestCase;

/**
 * A "story-updated" event on the article topic (MercurePublisherService::publishStoryUpdated) reaches the dashboard
 * through the real hub: assets/ts/story-badge.ts adds the "N sources" badge to a member's card, updates its count on
 * the next event, and the "N new" pill stays hidden.
 */
#[CoversNothing]
final class StoryBadgeE2ETest extends PantherTestCase
{
    use LogsInTrait;

    private const int STORY_ID = 2147483001;

    private const int ARTICLE_ID = 2147483002;

    private const string COUNT_SCRIPT = "return document.querySelector('[data-card-cluster=\"2147483001\"] [data-card-cluster-count]')?.textContent ?? null";

    public function testAStoryUpdateRendersAndUpdatesTheBadge(): void
    {
        $client = self::logIn();
        $client->waitFor('#article-feed');
        // A card of its own, so the test needs no articles in the database
        $client->executeScript(\sprintf(
            "document.getElementById('article-feed').insertAdjacentHTML('afterbegin', '<article data-article-card data-article-id=\"%d\"><div data-card-footer></div></article>')",
            self::ARTICLE_ID,
        ));
        $hub = self::getContainer()->get(HubInterface::class);

        // The page subscribes once loaded: publish until the badge shows
        for ($attempt = 0; $attempt < 30 && $client->executeScript(self::COUNT_SCRIPT) !== '3'; ++$attempt) {
            $this->publish($hub, 3);
            usleep(500_000);
        }

        self::assertSame('3', $client->executeScript(self::COUNT_SCRIPT));
        $this->publish($hub, 4);
        $client->waitForElementToContain('[data-card-cluster="2147483001"] [data-card-cluster-count]', '4', 10);

        self::assertSame(1, $client->executeScript("return document.querySelectorAll('[data-card-cluster=\"2147483001\"]').length"));
        self::assertSame('4 sources report this story', $client->executeScript("return document.querySelector('[data-card-cluster=\"2147483001\"]').title"));
        self::assertTrue($client->executeScript("return document.getElementById('new-articles-banner')?.classList.contains('hidden') ?? true"));
    }

    private function publish(HubInterface $hub, int $sources): void
    {
        $hub->publish(new Update('/articles', json_encode([
            'type' => 'story-updated',
            'clusterId' => self::STORY_ID,
            'sourceCount' => $sources,
            'articleCount' => $sources,
            'articleIds' => [self::ARTICLE_ID],
        ], JSON_THROW_ON_ERROR)));
    }
}
