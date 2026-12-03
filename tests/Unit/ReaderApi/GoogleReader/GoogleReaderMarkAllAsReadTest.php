<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderMarkAllAsRead;
use App\ReaderApi\GoogleReader\InvalidStreamException;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\ReaderApi\ValueObject\ReadBefore;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(GoogleReaderMarkAllAsRead::class)]
#[CoversClass(ReadBefore::class)]
final class GoogleReaderMarkAllAsReadTest extends TestCase
{
    private ReaderArticleRepositoryInterface&MockObject $reader;

    private MockClock $clock;

    private User $user;

    private GoogleReaderMarkAllAsRead $markAllAsRead;

    protected function setUp(): void
    {
        $this->reader = $this->createMock(ReaderArticleRepositoryInterface::class);
        $this->clock = new MockClock(new \DateTimeImmutable('2026-12-03 10:00:00.250000', new \DateTimeZone('Europe/Berlin')));
        $this->user = new User('reader@example.com', 'x');
        $this->markAllAsRead = new GoogleReaderMarkAllAsRead($this->reader, $this->clock);
    }

    /**
     * @return iterable<string, array{string, int|null, int|null, string|null}>
     */
    public static function streams(): iterable
    {
        yield 'reading list' => ['user/-/state/com.google/reading-list', null, null, null];
        yield 'reading list with the user id' => ['user/12/state/com.google/reading-list', null, null, null];
        yield 'feed' => ['feed/42', 42, null, null];
        yield 'label' => ['user/-/label/Tech & Science', null, null, 'Tech & Science'];
    }

    #[DataProvider('streams')]
    public function testAStreamIsMarkedReadUpToNow(string $streamId, ?int $sourceId, ?int $categoryId, ?string $label): void
    {
        $this->reader->expects(self::once())->method('markReadBefore')->with(
            $this->user,
            self::callback(static fn (ReadBefore $scope): bool => $scope->sourceId === $sourceId
                && $scope->categoryId === $categoryId
                && $scope->categoryName === $label
                && $scope->before->format('Y-m-d H:i:s.u P') === '2026-12-03 10:00:00.250000 +01:00'),
            self::callback(static fn (\DateTimeImmutable $readAt): bool => $readAt->format('Y-m-d H:i:s.u P') === '2026-12-03 10:00:00.250000 +01:00'),
        )->willReturn(3);

        self::assertSame(3, $this->markAllAsRead->mark($this->user, $streamId, null));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function timestamps(): iterable
    {
        yield 'microseconds' => ['1764752400123456', '2025-12-03 10:00:00 +01:00'];
        yield 'seconds' => ['1764752400', '2025-12-03 10:00:00 +01:00'];
        yield 'the last seconds value' => ['99999999999', '5138-11-16 10:46:39 +01:00'];
        yield 'the first microseconds value' => ['100000000000', '1970-01-02 04:46:40 +01:00'];
        yield 'zero' => ['0', '1970-01-01 01:00:00 +01:00'];
        yield 'empty' => ['', '2026-12-03 10:00:00 +01:00'];
    }

    #[DataProvider('timestamps')]
    public function testTsIsInMicrosecondsOrObviouslyInSeconds(string $timestamp, string $before): void
    {
        $this->reader->expects(self::once())->method('markReadBefore')->with(
            $this->user,
            self::callback(static fn (ReadBefore $scope): bool => $scope->sourceId === 7 && $scope->before->format('Y-m-d H:i:s P') === $before),
            self::anything(),
        )->willReturn(0);

        self::assertSame(0, $this->markAllAsRead->mark($this->user, 'feed/7', $timestamp));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function invalidStreams(): iterable
    {
        yield 'missing' => [null];
        yield 'starred' => ['user/-/state/com.google/starred'];
        yield 'read' => ['user/-/state/com.google/read'];
        yield 'unknown' => ['splice/abc'];
    }

    #[DataProvider('invalidStreams')]
    public function testOtherStreamsAreABadRequest(?string $streamId): void
    {
        $this->reader->expects(self::never())->method('markReadBefore');

        $this->expectException(InvalidStreamException::class);
        $this->markAllAsRead->mark($this->user, $streamId, null);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTimestamps(): iterable
    {
        yield 'a date' => ['2026-12-03'];
        yield 'negative' => ['-1'];
        yield 'a fraction' => ['1764752400.5'];
        yield 'a trailing line break' => ["1764752400\n"];
        yield 'too long' => ['1234567890123456789'];
    }

    #[DataProvider('invalidTimestamps')]
    public function testATsThatIsNoNumberIsABadRequest(string $timestamp): void
    {
        $this->reader->expects(self::never())->method('markReadBefore');

        try {
            $this->markAllAsRead->mark($this->user, 'feed/7', $timestamp);
            self::fail('A bad request was expected.');
        } catch (BadRequestHttpException $exception) {
            self::assertSame('The timestamp (ts) must be a number of microseconds.', $exception->getMessage());
        }
    }
}
