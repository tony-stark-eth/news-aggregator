<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Article card, mood control and reader pane of the dashboard (docs/ux/audit-2026-12.md, UX-08 to UX-11, UX-26, UX-27).
 */
#[CoversNothing]
final class ArticleCardTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        /** @var UserRepository $repository */
        $repository = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('test@example.com', 'hashed');
        }

        // Every page behind the firewall needs ROLE_ADMIN; another test may have left a user without it
        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testCardShowsToneScoreAndAtMostThreeKeywords(): void
    {
        $source = $this->source();
        $article = $this->article($source, 'An upbeat story', 0.64);
        $article->setScore(0.77);
        $article->setKeywords(['one', 'two', 'three', 'four', 'five']);
        $article->setContentFullText("First paragraph.\n\nSecond paragraph.");
        $this->em->flush();

        $crawler = $this->client->request('GET', '/?source=' . (int) $source->getId());

        self::assertResponseIsSuccessful();
        $card = $crawler->filter(sprintf('[data-article-card][data-article-id="%d"]', (int) $article->getId()));
        self::assertCount(1, $card);
        self::assertSame('article-unread', $this->readState($card->attr('class')));
        self::assertCount(1, $card->filter('.unread-dot'));
        self::assertSame('Upbeat +0.6', $this->squish($card->filter('[data-card-tone]')->text()));
        self::assertSame('Score 77', $this->squish($card->filter('[data-card-score]')->text()));
        self::assertSame('Keywords: one · two · three', $this->squish($card->filter('[data-lang-keywords]')->text()));
        self::assertCount(1, $card->filter('[data-reader-open]'));
        self::assertCount(1, $card->filter('[data-bookmark-button][aria-label="Bookmark article"]'));
    }

    public function testWeakSentimentHasNoToneChipAndArticlesWithoutFullTextLinkToTheSource(): void
    {
        $source = $this->source();
        $article = $this->article($source, 'A plain story', -0.1);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/?source=' . (int) $source->getId());

        $card = $crawler->filter(sprintf('[data-article-card][data-article-id="%d"]', (int) $article->getId()));
        self::assertCount(0, $card->filter('[data-card-tone]'));
        self::assertCount(0, $card->filter('[data-reader-open]'));
        self::assertStringContainsString('Source', $card->filter('a.article-link.btn')->text());
    }

    public function testACardOfAStoryNamesTheNumberOfSources(): void
    {
        $source = $this->source();
        $article = $this->article($source, 'Story told by three outlets', null);
        $others = [$this->article($this->source(), 'The same story elsewhere', null), $this->article($this->source(), 'And a third time', null)];
        $single = $this->article($source, 'A story nobody else has', null);
        $stories = self::getContainer()->get(StoryClusterRepositoryInterface::class);
        $cluster = new StoryCluster(new \DateTimeImmutable('-1 hour'), new \DateTimeImmutable());
        $stories->save($cluster);
        $stories->attach($cluster, array_map(static fn (Article $member): int => (int) $member->getId(), [$article, ...$others]));
        $this->em->clear();

        $crawler = $this->client->request('GET', '/?source=' . (int) $source->getId());

        $badge = $crawler->filter(sprintf('[data-article-card][data-article-id="%d"] [data-card-cluster]', (int) $article->getId()));
        self::assertCount(1, $badge);
        self::assertSame((string) $cluster->getId(), $badge->attr('data-card-cluster'));
        self::assertSame('3 sources', $this->squish($badge->text()));
        self::assertSame('/stories/' . (int) $cluster->getId(), $badge->attr('href'));
        self::assertNotNull($badge->attr('data-story-open'));
        self::assertCount(0, $crawler->filter(sprintf('[data-article-card][data-article-id="%d"] [data-card-cluster]', (int) $single->getId())));
    }

    public function testACardOfALiftedStoryKeepsItsOwnTimeAndSaysWhenANewSourceJoined(): void
    {
        $source = $this->source();
        $article = $this->article($source, 'Story first told here', null);
        $article->setPublishedAt(new \DateTimeImmutable('-3 hours'));
        $other = $this->article($this->source(), 'Story told again elsewhere', null);
        $joinedAt = new \DateTimeImmutable('-1 hour');
        $other->setPublishedAt($joinedAt);
        $this->em->flush();
        $stories = self::getContainer()->get(StoryClusterRepositoryInterface::class);
        $cluster = new StoryCluster(new \DateTimeImmutable('-3 hours'), new \DateTimeImmutable('-1 hour'));
        $stories->save($cluster);
        $stories->attach($cluster, [(int) $article->getId(), (int) $other->getId()]);
        $this->em->clear();

        $crawler = $this->client->request('GET', '/?source=' . (int) $source->getId());

        $card = $crawler->filter(sprintf('[data-article-card][data-article-id="%d"]', (int) $article->getId()));
        self::assertSame($article->getPublishedAt()?->format('Y-m-d H:i'), $card->filter('[data-card-meta] time')->first()->text());
        $lifted = $card->filter('[data-card-lifted]');
        self::assertCount(1, $lifted);
        self::assertSame('· new source ' . $joinedAt->format('Y-m-d H:i'), $this->squish($lifted->text()));
        self::assertSame($joinedAt->format('c'), $lifted->filter('time')->attr('datetime'));
    }

    public function testDashboardHasTheMoodControlTheReaderPaneAndTheNewArticlesPill(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('details[data-mood] input#sentiment-slider[type="range"][aria-valuetext]');
        self::assertSelectorExists('label[for="sentiment-slider"]');
        self::assertSelectorExists('[data-mood-reset]');
        self::assertSelectorExists('aside#reader-pane [data-reader-close]');
        self::assertSelectorExists('#reader-pane-body');
        self::assertSelectorExists('button#new-articles-banner.hidden');
        self::assertSelectorNotExists('#sentiment-notice');
        self::assertCount(1, $crawler->filter('#sentiment-slider'));
    }

    public function testOtherPagesHaveNoMoodControl(): void
    {
        $this->client->request('GET', '/sources');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#sentiment-slider');
    }

    public function testReaderSplitsPlainTextIntoParagraphs(): void
    {
        $article = $this->article($this->source(), 'A long story', null);
        $article->setContentFullText("First paragraph.\n\n  Second paragraph.\n");
        $this->em->flush();

        $crawler = $this->client->request('GET', sprintf('/articles/%d/content', (int) $article->getId()));

        self::assertResponseIsSuccessful();
        self::assertSame(['First paragraph.', 'Second paragraph.'], $crawler->filter('.reader-body p')->each(
            static fn (Crawler $paragraph): string => $paragraph->text(),
        ));
        self::assertSelectorTextSame('[data-reader-title]', 'A long story');
        self::assertSelectorExists('[data-reader-close]');
    }

    private function source(): Source
    {
        $slug = 'card-test-' . bin2hex(random_bytes(4));
        $category = new Category('Card test', $slug, 10, '#3B82F6');
        $this->em->persist($category);
        $source = new Source('Card source', 'https://example.com/' . $slug . '.xml', $category, new \DateTimeImmutable());
        $this->em->persist($source);

        return $source;
    }

    private function article(Source $source, string $title, ?float $sentiment): Article
    {
        $article = new Article($title, 'https://example.com/' . bin2hex(random_bytes(6)), $source, new \DateTimeImmutable());
        $article->setCategory($source->getCategory());
        $article->setSentimentScore($sentiment);
        $this->em->persist($article);
        $this->em->flush();

        return $article;
    }

    private function readState(?string $class): ?string
    {
        foreach (explode(' ', (string) $class) as $name) {
            if (\in_array($name, ['article-read', 'article-unread'], true)) {
                return $name;
            }
        }

        return null;
    }

    private function squish(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
