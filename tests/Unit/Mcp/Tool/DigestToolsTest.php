<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Tool;

use App\Digest\Entity\DigestConfig;
use App\Digest\Entity\DigestLog;
use App\Digest\Repository\DigestConfigRepositoryInterface;
use App\Digest\Repository\DigestLogRepositoryInterface;
use App\Mcp\McpCaller;
use App\Mcp\Tool\DigestTools;
use App\User\Entity\User;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(DigestTools::class)]
#[UsesClass(McpCaller::class)]
final class DigestToolsTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = new User('mcp@example.com', 'hashed');
    }

    public function testNeedsATokenUser(): void
    {
        $logs = $this->createMock(DigestLogRepositoryInterface::class);
        $logs->expects(self::never())->method('findRecentForUser');
        $configs = $this->createMock(DigestConfigRepositoryInterface::class);
        $configs->expects(self::never())->method('findByNameAndUser');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('An API token is required.');

        $this->tools($logs, $configs, signedIn: false)->latestDigest();
    }

    public function testWithoutANameTheNewestDigestOfAllIsReturnedAsMarkdown(): void
    {
        $digest = $this->digest(5, 'Morning', "\n  ## Chips\n\nA fab stops.\n\n ", 12);
        $logs = $this->createMock(DigestLogRepositoryInterface::class);
        $logs->expects(self::once())->method('findRecentForUser')->with($this->user, 1, null)->willReturn([$digest]);
        $configs = $this->createMock(DigestConfigRepositoryInterface::class);
        $configs->expects(self::never())->method('findByNameAndUser');
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->expects(self::once())->method('generate')
            ->with('app_digests_log_view', [
                'id' => 5,
            ], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('https://news.test/digests/log/5');

        $result = $this->tools($logs, $configs, $urls)->latestDigest();

        self::assertSame(
            "# Morning\n\nGenerated 2026-12-03T07:00:00+00:00 from 12 articles: https://news.test/digests/log/5\n\n## Chips\n\nA fab stops.\n",
            $result->text,
        );
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function noName(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'blank' => ['   '];
    }

    #[DataProvider('noName')]
    public function testANullOrBlankNameMeansAllDigests(?string $name): void
    {
        $logs = $this->createMock(DigestLogRepositoryInterface::class);
        $logs->expects(self::once())->method('findRecentForUser')->with($this->user, 1, null)->willReturn([$this->digest(1, 'A', 'x', 1)]);
        $configs = $this->createMock(DigestConfigRepositoryInterface::class);
        $configs->expects(self::never())->method('findByNameAndUser');

        $this->tools($logs, $configs)->latestDigest($name);
    }

    public function testANameIsTrimmedAndLooksUpOneDigestOfTheCaller(): void
    {
        $digest = $this->digest(6, 'Evening', 'Text', 1);
        $config = $digest->getDigestConfig();
        $configs = $this->createMock(DigestConfigRepositoryInterface::class);
        $configs->expects(self::once())->method('findByNameAndUser')->with('Evening', $this->user)->willReturn($config);
        $logs = $this->createMock(DigestLogRepositoryInterface::class);
        $logs->expects(self::once())->method('findRecentForUser')->with($this->user, 1, $config)->willReturn([$digest]);

        $result = $this->tools($logs, $configs)->latestDigest('  Evening ');

        self::assertIsString($result->text);
        self::assertStringStartsWith("# Evening\n\n", $result->text);
    }

    public function testAnUnknownNameIsAToolError(): void
    {
        $configs = $this->createMock(DigestConfigRepositoryInterface::class);
        $configs->expects(self::once())->method('findByNameAndUser')->with('Nope', $this->user)->willReturn(null);
        $logs = $this->createMock(DigestLogRepositoryInterface::class);
        $logs->expects(self::never())->method('findRecentForUser');

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('You have no digest named "Nope".');

        $this->tools($logs, $configs)->latestDigest(' Nope ');
    }

    public function testNoDigestAtAllIsAToolError(): void
    {
        $logs = $this->createStub(DigestLogRepositoryInterface::class);
        $logs->method('findRecentForUser')->willReturn([]);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('No digest has been generated yet.');

        $this->tools($logs)->latestDigest();
    }

    public function testANamedDigestNotYetGeneratedIsAToolError(): void
    {
        $config = new DigestConfig('Evening', '0 7 * * *', $this->user, new \DateTimeImmutable());
        $configs = $this->createStub(DigestConfigRepositoryInterface::class);
        $configs->method('findByNameAndUser')->willReturn($config);
        $logs = $this->createStub(DigestLogRepositoryInterface::class);
        $logs->method('findRecentForUser')->willReturn([]);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('The digest "Evening" has not been generated yet.');

        $this->tools($logs, $configs)->latestDigest('Evening');
    }

    private function tools(
        DigestLogRepositoryInterface $logs,
        ?DigestConfigRepositoryInterface $configs = null,
        ?UrlGeneratorInterface $urls = null,
        bool $signedIn = true,
    ): DigestTools {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($signedIn ? $this->user : null);
        if (! $urls instanceof UrlGeneratorInterface) {
            $urls = $this->createStub(UrlGeneratorInterface::class);
            $urls->method('generate')->willReturn('https://news.test/x');
        }

        return new DigestTools(
            new McpCaller($security),
            $logs,
            $configs ?? $this->createStub(DigestConfigRepositoryInterface::class),
            $urls,
        );
    }

    private function digest(int $id, string $name, string $content, int $count): DigestLog
    {
        $config = new DigestConfig($name, '0 7 * * *', $this->user, new \DateTimeImmutable('2026-12-01T00:00:00+00:00'));
        $log = new DigestLog($config, new \DateTimeImmutable('2026-12-03T07:00:00+00:00'), $count, $content, true);
        new \ReflectionProperty(DigestLog::class, 'id')->setValue($log, $id);

        return $log;
    }
}
