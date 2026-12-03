<?php

declare(strict_types=1);

namespace App\Tests\Functional\Article;

use App\Article\Entity\Article;
use App\Article\Entity\StoryCluster;
use App\Article\Repository\StoryClusterRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\UserArticleReadRepositoryInterface;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The story page, the story in the reader pane and the story read state (docs/todo/package-15-story-clusters.md,
 * step 3).
 */
#[CoversNothing]
final class StoryPageTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private User $user;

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
            $user = new User('story@example.com', 'hashed');
        }

        // Every page behind the firewall needs ROLE_ADMIN; another test may have left a user without it
        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);
        $this->user = $user;
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testThePageShowsTheMembersAsATimeline(): void
    {
        [$story, $wire, $copy, $own] = $this->story();

        $crawler = $this->client->request('GET', '/stories/' . (int) $story->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1[data-reader-title]', 'Storm closes the harbour');
        self::assertSame('3 sources, 3 articles', $this->squish($crawler->filter('[data-story-sources]')->text()));
        self::assertSelectorExists('[data-story-updated]');
        self::assertSame([(string) $wire->getId(), (string) $copy->getId(), (string) $own->getId()], $crawler->filter('[data-story-member]')->each(
            static fn (Crawler $member): string => (string) $member->attr('data-article-id'),
        ));
        self::assertSame(['first', '+30 min', '+2 h'], $crawler->filter('[data-story-offset]')->each(
            static fn (Crawler $offset): string => $offset->text(),
        ));

        $members = $crawler->filter('[data-story-member]');
        self::assertSame('Same text as Wire service', $this->squish($members->eq(1)->filter('[data-story-same-text]')->text()));
        self::assertSame('Original: Sturm schließt den Hafen', $this->squish($members->eq(2)->filter('[data-story-original]')->text()));
        self::assertSame('Stresses: ferries', $this->squish($members->eq(2)->filter('[data-story-stresses]')->text()));
        self::assertSame('Tense −0.6', $this->squish($members->eq(0)->filter('[data-story-tone]')->text()));
        self::assertCount(1, $members->eq(2)->filter('[data-story-member-read="/articles/' . (int) $own->getId() . '/content"]'));
        self::assertCount(0, $members->eq(0)->filter('[data-story-member-read]'));
        self::assertSame('https://example.com/news/own', $members->eq(2)->filter('a.article-link[data-lang-title]')->attr('href'));
        self::assertSame(['lowest', 'mean', 'highest'], $crawler->filter('[data-story-sentiment] > span > span:first-child')->each(
            static fn (Crawler $label): string => $label->text(),
        ));
        self::assertSelectorNotExists('[data-story-hidden]');
        self::assertSelectorExists('form[data-story-mark-read] input[name="_token"]');
        self::assertSelectorNotExists('[data-story-overview]');
        self::assertSelectorNotExists('[data-coverage-stresses]');
        self::assertSelectorNotExists('[data-coverage-omits]');
    }

    public function testAStoredAiComparisonAddsTheOverviewAndTheNotes(): void
    {
        [$story, $wire, $copy, $own] = $this->story();
        $stored = $this->em->find(StoryCluster::class, $story->getId());
        self::assertInstanceOf(StoryCluster::class, $stored);
        $stored->storeCoverage([
            'overview' => 'All three report the closed harbour; only the radio names the ferries.',
            'sources' => [
                [
                    'article_id' => (int) $wire->getId(),
                    'stresses' => 'The wind speed.',
                    'omits' => 'The ferries.',
                ],
                [
                    'article_id' => (int) $own->getId(),
                    'stresses' => 'The stopped ferries.',
                    'omits' => null,
                ],
            ],
            'model' => 'model/a',
        ], 3);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/stories/' . (int) $story->getId());

        self::assertResponseIsSuccessful();
        self::assertSame('Overview AI All three report the closed harbour; only the radio names the ferries.', $this->squish($crawler->filter('[data-story-overview]')->text()));
        $members = $crawler->filter('[data-story-member]');
        self::assertSame('Stresses: The wind speed. AI', $this->squish($members->eq(0)->filter('[data-coverage-stresses]')->text()));
        self::assertSame('Leaves out: The ferries. AI', $this->squish($members->eq(0)->filter('[data-coverage-omits]')->text()));
        self::assertCount(0, $members->eq(1)->filter('[data-coverage-stresses], [data-coverage-omits]'));
        self::assertSame('Stresses: The stopped ferries. AI', $this->squish($members->eq(2)->filter('[data-coverage-stresses]')->text()));
        self::assertCount(0, $members->eq(2)->filter('[data-coverage-omits], [data-story-stresses]'));
        self::assertSame('Written by AI', $crawler->filter('[data-story-overview] [title]')->attr('title'));
        self::assertSame((string) $copy->getId(), $members->eq(1)->attr('data-article-id'));
    }

    public function testTheReaderPaneGetsTheStoryWithoutThePage(): void
    {
        [$story] = $this->story();

        $this->client->request('GET', '/stories/' . (int) $story->getId(), server: [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('section[data-story] h2[data-reader-title]');
        self::assertSelectorNotExists('[data-tab-bar]');
        self::assertResponseHeaderSame('Vary', 'X-Requested-With');
    }

    public function testAnUnknownStoryIsNotFound(): void
    {
        $this->client->request('GET', '/stories/2147483000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testMutedMembersAreHiddenAndCounted(): void
    {
        [$story, $wire, $copy] = $this->story();
        $this->mute($wire);

        $crawler = $this->client->request('GET', '/stories/' . (int) $story->getId());

        self::assertResponseIsSuccessful();
        self::assertSame('1 article hidden by your mute rules.', $this->squish($crawler->filter('[data-story-hidden]')->text()));
        self::assertCount(2, $crawler->filter('[data-story-member]'));
        self::assertSame('first', $crawler->filter('[data-story-member][data-article-id="' . (int) $copy->getId() . '"] [data-story-offset]')->text());
        self::assertSelectorNotExists('[data-story-same-text]');
    }

    public function testMarkStoryReadMarksEveryVisibleMember(): void
    {
        [$story, $wire, $copy, $own] = $this->story();
        $this->mute($own);
        $crawler = $this->client->request('GET', '/stories/' . (int) $story->getId());
        $token = (string) $crawler->filter('form[data-story-mark-read] input[name="_token"]')->attr('value');

        $crawler = $this->client->request('POST', '/stories/' . (int) $story->getId() . '/read', [
            '_token' => $token,
        ], server: [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(['article-read', 'article-read'], $crawler->filter('[data-story-member]')->each(
            fn (Crawler $member): ?string => $this->readState($member->attr('class')),
        ));
        self::assertSame([(int) $wire->getId(), (int) $copy->getId()], $this->readIds([$wire, $copy, $own]));
    }

    public function testMarkStoryReadWithoutScriptGoesBackToTheStory(): void
    {
        [$story] = $this->story();
        $crawler = $this->client->request('GET', '/stories/' . (int) $story->getId());
        $form = $crawler->filter('form[data-story-mark-read]')->form();

        $this->client->submit($form);

        self::assertResponseRedirects('/stories/' . (int) $story->getId());
    }

    public function testMarkStoryReadNeedsTheToken(): void
    {
        [$story, $wire] = $this->story();

        $this->client->request('POST', '/stories/' . (int) $story->getId() . '/read', [
            '_token' => 'wrong',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->readIds([$wire]));
    }

    public function testOpeningAnArticleOfAStoryMarksTheVisibleMembers(): void
    {
        [, $wire, $copy, $own] = $this->story();
        $this->mute($wire);

        $this->client->request('POST', '/articles/' . (int) $own->getId() . '/read?story=1', server: [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame([(int) $copy->getId(), (int) $own->getId()], $this->readIds([$wire, $copy, $own]));
    }

    public function testScrollingPastAnArticleOfAStoryMarksOnlyThatArticle(): void
    {
        [, $wire, $copy, $own] = $this->story();

        $this->client->request('POST', '/articles/' . (int) $copy->getId() . '/read', server: [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame([(int) $copy->getId()], $this->readIds([$wire, $copy, $own]));
    }

    /**
     * Three sources: a wire report, a copy of it 30 minutes later and a translated report of its own two hours later.
     *
     * @return array{StoryCluster, Article, Article, Article}
     */
    private function story(): array
    {
        $start = new \DateTimeImmutable('-3 hours');
        $wire = $this->article('Wire service', 'Storm closes the harbour', $start, 'wire');
        $wire->setFingerprint('fp-storm');
        $wire->setSentimentScore(-0.6);
        $wire->setKeywords(['storm', 'harbour']);
        $copy = $this->article('Daily paper', 'Storm closes harbour', $start->modify('+30 minutes'), 'copy');
        $copy->setFingerprint('fp-storm');
        $copy->setSentimentScore(-0.2);
        $copy->setKeywords(['storm', 'harbour']);
        $own = $this->article('Regional radio', 'Storm shuts the harbour, ferries stop', $start->modify('+2 hours'), 'own');
        $own->setTitleOriginal('Sturm schließt den Hafen');
        $own->setSentimentScore(0.4);
        $own->setKeywords(['storm', 'ferries']);
        $own->setContentFullText('The full report.');
        $this->em->flush();

        $stories = self::getContainer()->get(StoryClusterRepositoryInterface::class);
        $story = new StoryCluster($start, $start->modify('+2 hours'));
        $stories->save($story);
        $stories->attach($story, [(int) $wire->getId(), (int) $copy->getId(), (int) $own->getId()]);
        $this->em->clear();
        $this->user = $this->em->find(User::class, $this->user->getId()) ?? $this->user;

        return [$story, $wire, $copy, $own];
    }

    private function mute(Article $article): void
    {
        $source = $this->em->find(Source::class, $article->getSource()->getId());
        self::assertInstanceOf(Source::class, $source);
        $this->em->persist(MuteRule::forSource($this->user, $source, new \DateTimeImmutable()));
        $this->em->flush();
    }

    private function article(string $sourceName, string $title, \DateTimeImmutable $publishedAt, string $path): Article
    {
        $slug = 'story-test-' . bin2hex(random_bytes(4));
        $category = new Category('Story test', $slug, 10, '#3B82F6');
        $this->em->persist($category);
        $source = new Source($sourceName, 'https://example.com/' . $slug . '.xml', $category, new \DateTimeImmutable());
        $this->em->persist($source);
        $article = new Article($title, 'https://example.com/news/' . $path, $source, new \DateTimeImmutable());
        $article->setPublishedAt($publishedAt);
        $article->setCategory($category);
        $this->em->persist($article);
        $this->em->flush();

        return $article;
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<int>
     */
    private function readIds(array $articles): array
    {
        $ids = array_map(static fn (Article $article): int => (int) $article->getId(), $articles);
        $user = $this->em->find(User::class, $this->user->getId());
        self::assertInstanceOf(User::class, $user);
        $read = array_keys(self::getContainer()->get(UserArticleReadRepositoryInterface::class)->findReadArticleIdsForUser($user, $ids));
        sort($read);

        return $read;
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
