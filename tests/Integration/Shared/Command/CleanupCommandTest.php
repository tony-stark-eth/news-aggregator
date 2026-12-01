<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Command;

use App\Article\Entity\Article;
use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\Notification\Entity\AlertRule;
use App\Notification\Entity\NotificationLog;
use App\Notification\ValueObject\AlertRuleType;
use App\Shared\Command\CleanupCommand;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Entity\UserArticleBookmark;
use App\User\Entity\UserArticleRead;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs against PostgreSQL on purpose: the foreign keys from read states, bookmarks and
 * notification logs to article have no ON DELETE rule, which made the old cleanup fail (#250).
 */
#[CoversClass(CleanupCommand::class)]
final class CleanupCommandTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private Source $source;

    private User $user;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $category = new Category('Cleanup', 'cleanup-test', 10, '#3B82F6');
        $this->em->persist($category);
        $this->source = new Source('Cleanup Source', 'https://example.com/cleanup-feed', $category, new \DateTimeImmutable());
        $this->em->persist($this->source);
        $this->user = new User('cleanup@example.com', 'hashed');
        $this->em->persist($this->user);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testDeletesExpiredArticlesWithTheirReadStatesAndNotificationLogs(): void
    {
        $old = new \DateTimeImmutable('-100 days');
        $plain = $this->article('plain', $old);
        $read = $this->article('read', $old);
        $notified = $this->article('notified', $old);
        $fresh = $this->article('fresh', new \DateTimeImmutable('-80 days'));

        $rule = $this->alertRule();
        $this->em->persist(new UserArticleRead($this->user, $read, $old));
        $this->em->persist(new UserArticleRead($this->user, $fresh, new \DateTimeImmutable('-1 day')));
        // Younger than the log retention, so only the article's removal can take it away
        $this->em->persist(new NotificationLog($rule, $notified, 'keyword', true, new \DateTimeImmutable('-1 day')));
        $this->em->flush();
        $expiredIds = [$plain->getId(), $read->getId(), $notified->getId()];
        $freshId = $fresh->getId();

        $tester = $this->runCleanup();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Deleted 3 old articles', $tester->getDisplay());
        self::assertSame(0, $this->rowCount('SELECT COUNT(*) FROM article WHERE id IN (?, ?, ?)', $expiredIds));
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM article WHERE id = ?', [$freshId]));
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM user_article_read WHERE article_id = ?', [$freshId]));
        self::assertSame(0, $this->rowCount('SELECT COUNT(*) FROM user_article_read WHERE article_id IN (?, ?, ?)', $expiredIds));
        self::assertSame(0, $this->rowCount('SELECT COUNT(*) FROM notification_log WHERE article_id IN (?, ?, ?)', $expiredIds));
    }

    public function testKeepsBookmarkedArticlesAndTheirReadStatesRegardlessOfAge(): void
    {
        $old = new \DateTimeImmutable('-400 days');
        $bookmarked = $this->article('bookmarked', $old);
        $this->em->persist(new UserArticleBookmark($this->user, $bookmarked, $old));
        $this->em->persist(new UserArticleRead($this->user, $bookmarked, $old));
        $this->em->flush();
        $id = $bookmarked->getId();

        $tester = $this->runCleanup();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM article WHERE id = ?', [$id]));
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM user_article_bookmark WHERE article_id = ?', [$id]));
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM user_article_read WHERE article_id = ?', [$id]));
    }

    public function testDeletesLogsOlderThanTheLogRetention(): void
    {
        $article = $this->article('logged', new \DateTimeImmutable('-2 days'));
        $rule = $this->alertRule();
        $oldLog = new NotificationLog($rule, $article, 'keyword', true, new \DateTimeImmutable('-40 days'));
        $newLog = new NotificationLog($rule, $article, 'keyword', true, new \DateTimeImmutable('-20 days'));
        $this->em->persist($oldLog);
        $this->em->persist($newLog);

        $config = new DigestConfig('Cleanup Digest', '0 8 * * *', $this->user, new \DateTimeImmutable());
        $this->em->persist($config);
        $oldDigest = new DigestLog($config, new \DateTimeImmutable('-40 days'), 1, 'old', true);
        $newDigest = new DigestLog($config, new \DateTimeImmutable('-20 days'), 1, 'new', true);
        $this->em->persist($oldDigest);
        $this->em->persist($newDigest);
        $this->em->flush();

        $tester = $this->runCleanup();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(0, $this->rowCount('SELECT COUNT(*) FROM notification_log WHERE id = ?', [$oldLog->getId()]));
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM notification_log WHERE id = ?', [$newLog->getId()]));
        self::assertSame(0, $this->rowCount('SELECT COUNT(*) FROM digest_log WHERE id = ?', [$oldDigest->getId()]));
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM digest_log WHERE id = ?', [$newDigest->getId()]));
    }

    private function runCleanup(): CommandTester
    {
        $tester = new CommandTester(self::getContainer()->get(CleanupCommand::class));
        $tester->execute([]);

        return $tester;
    }

    private function article(string $slug, \DateTimeImmutable $fetchedAt): Article
    {
        $article = new Article('Cleanup ' . $slug, 'https://example.com/cleanup/' . $slug, $this->source, $fetchedAt);
        $this->em->persist($article);

        return $article;
    }

    private function alertRule(): AlertRule
    {
        $rule = new AlertRule('Cleanup Rule', AlertRuleType::Keyword, $this->user, new \DateTimeImmutable());
        $this->em->persist($rule);

        return $rule;
    }

    /**
     * @param list<int|null> $params
     */
    private function rowCount(string $sql, array $params): int
    {
        $value = $this->em->getConnection()->fetchOne($sql, $params);

        return is_numeric($value) ? (int) $value : -1;
    }
}
