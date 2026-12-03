<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\GoogleReaderUnreadCounts;
use App\ReaderApi\Repository\ReaderStreamRepositoryInterface;
use App\ReaderApi\ValueObject\UnreadCount;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GoogleReaderUnreadCounts::class)]
#[CoversClass(UnreadCount::class)]
final class GoogleReaderUnreadCountsTest extends TestCase
{
    public function testFeedsLabelsAndTheReadingListAreCounted(): void
    {
        $user = new User('reader@example.com', 'x');
        $tech = new Category('Tech', 'tech', 1, '#000000');
        $streams = $this->createMock(ReaderStreamRepositoryInterface::class);
        $streams->expects(self::once())->method('countUnreadBySource')->with($user)->willReturn([
            new UnreadCount(3, 4, new \DateTimeImmutable('2026-12-03 08:00:00+00:00')),
            new UnreadCount(5, 2, new \DateTimeImmutable('2026-12-03 09:00:00+00:00')),
            new UnreadCount(6, 1, new \DateTimeImmutable('2026-12-03 07:00:00+00:00')),
            new UnreadCount(99, 10, new \DateTimeImmutable('2026-12-03 10:00:00+00:00')),
        ]);
        $sources = $this->createStub(SourceRepositoryInterface::class);
        $sources->method('findAll')->willReturn([
            $this->source(3, $tech),
            $this->source(5, $tech),
            $this->source(6, new Category('Sport', 'sport', 2, '#000000')),
            $this->source(7, $tech),
        ]);

        self::assertSame([
            'max' => 17,
            'unreadcounts' => [
                $this->row('feed/3', 4, '1796284800000000'),
                $this->row('feed/5', 2, '1796288400000000'),
                $this->row('feed/6', 1, '1796281200000000'),
                $this->row('feed/99', 10, '1796292000000000'),
                $this->row('user/-/label/Tech', 6, '1796288400000000'),
                $this->row('user/-/label/Sport', 1, '1796281200000000'),
                $this->row('user/-/state/com.google/reading-list', 17, '1796292000000000'),
            ],
        ], new GoogleReaderUnreadCounts($streams, $sources)->answer($user));
    }

    public function testWithNothingUnreadOnlyTheEmptyReadingListIsLeft(): void
    {
        $streams = $this->createStub(ReaderStreamRepositoryInterface::class);
        $streams->method('countUnreadBySource')->willReturn([]);

        self::assertSame([
            'max' => 0,
            'unreadcounts' => [$this->row('user/-/state/com.google/reading-list', 0, '0')],
        ], new GoogleReaderUnreadCounts($streams, $this->createStub(SourceRepositoryInterface::class))->answer(new User('reader@example.com', 'x')));
    }

    /**
     * @return array{id: string, count: int, newestItemTimestampUsec: string}
     */
    private function row(string $id, int $count, string $newest): array
    {
        return [
            'id' => $id,
            'count' => $count,
            'newestItemTimestampUsec' => $newest,
        ];
    }

    private function source(int $id, Category $category): Source
    {
        $source = new Source('Feed ' . $id, 'https://example.com/' . $id . '.xml', $category, new \DateTimeImmutable('2026-12-01'));
        new \ReflectionProperty(Source::class, 'id')->setValue($source, $id);

        return $source;
    }
}
