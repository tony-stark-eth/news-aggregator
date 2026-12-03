<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\InvalidStreamException;
use App\ReaderApi\GoogleReader\RawParameters;
use App\ReaderApi\GoogleReader\StreamId;
use App\ReaderApi\GoogleReader\StreamQuery;
use App\ReaderApi\GoogleReader\StreamType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StreamQuery::class)]
#[CoversClass(InvalidStreamException::class)]
final class StreamQueryTest extends TestCase
{
    public function testWithoutParametersItIsTheNewestTwenty(): void
    {
        $query = StreamQuery::fromParameters(RawParameters::parse(''), 'feed/3', 1000);

        self::assertSame(StreamType::Feed, $query->stream->type);
        self::assertSame(3, $query->stream->feedId);
        self::assertSame(20, $query->count);
        self::assertNull($query->after);
        self::assertSame([], $query->exclude);
        self::assertSame([], $query->include);
        self::assertNull($query->olderThan);
        self::assertNull($query->newerThan);
        self::assertFalse($query->oldestFirst);
    }

    public function testTheConstructorDefaultsToTheNewestTwenty(): void
    {
        $query = new StreamQuery(StreamId::parse(StreamId::READING_LIST) ?? throw new \LogicException());

        self::assertSame(20, $query->count);
        self::assertNull($query->after);
        self::assertSame([], $query->exclude);
        self::assertSame([], $query->include);
        self::assertNull($query->olderThan);
        self::assertNull($query->newerThan);
        self::assertFalse($query->oldestFirst);
    }

    public function testItReadsEveryParameter(): void
    {
        $query = StreamQuery::fromParameters(RawParameters::parse(
            'n=50&c=ff&xt=user%2F-%2Fstate%2Fcom.google%2Fread&xt=feed%2F9&it=user%2F-%2Fstate%2Fcom.google%2Fstarred&ot=1796284800&nt=1796198400&r=o',
        ), StreamId::READING_LIST, 1000);

        self::assertSame(StreamType::ReadingList, $query->stream->type);
        self::assertSame(50, $query->count);
        self::assertSame(255, $query->after);
        self::assertSame([StreamType::Read, StreamType::Feed], array_map(static fn (StreamId $stream): StreamType => $stream->type, $query->exclude));
        self::assertSame(9, $query->exclude[1]->feedId);
        self::assertSame([StreamType::Starred], array_map(static fn (StreamId $stream): StreamType => $stream->type, $query->include));
        self::assertSame(1796284800, $query->olderThan);
        self::assertSame(1796198400, $query->newerThan);
        self::assertTrue($query->oldestFirst);
    }

    public function testTheCountStaysBetweenOneAndTheMaximum(): void
    {
        foreach ([
            'n=10000' => 1000,
            'n=1000' => 1000,
            'n=999' => 999,
            'n=0' => 1,
            'n=1' => 1,
            'n=-5' => 20,
            'n=abc' => 20,
            'n=' => 20,
            'n=12x' => 20,
        ] as $parameters => $count) {
            self::assertSame($count, StreamQuery::fromParameters(RawParameters::parse($parameters), 'feed/1', 1000)->count, $parameters);
        }
    }

    public function testOnlyROMeansOldestFirstAndOnlyDigitsAreTimes(): void
    {
        $query = StreamQuery::fromParameters(RawParameters::parse('r=n&ot=-1&nt=17962848001796284800'), 'feed/1', 1000);

        self::assertFalse($query->oldestFirst);
        self::assertNull($query->olderThan);
        self::assertNull($query->newerThan, 'more than 18 digits');
        self::assertNull(StreamQuery::fromParameters(RawParameters::parse('ot=17%0A'), 'feed/1', 1000)->olderThan, 'a trailing newline');
        self::assertSame(17, StreamQuery::fromParameters(RawParameters::parse('ot=17'), 'feed/1', 1000)->olderThan);
    }

    public function testAnUnknownStreamIsABadRequest(): void
    {
        try {
            StreamQuery::fromParameters(RawParameters::parse(''), 'user/-/state/com.google/fresh', 1000);
            self::fail('An unknown stream must be refused.');
        } catch (InvalidStreamException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertSame([], $exception->getHeaders());
            self::assertSame('Unknown stream id "user/-/state/com.google/fresh".', $exception->getMessage());
        }
    }

    public function testAMissingStreamIsABadRequest(): void
    {
        self::assertSame('The stream id (s) is missing.', $this->refusal('', null));
    }

    public function testAnUnknownExcludedStreamIsABadRequest(): void
    {
        self::assertSame('Unknown stream id "user/-/state/com.google/kept-unread".', $this->refusal('xt=user/-/state/com.google/kept-unread', 'feed/1'));
    }

    public function testAnUnknownIncludedStreamIsABadRequest(): void
    {
        $this->expectException(InvalidStreamException::class);

        StreamQuery::fromParameters(RawParameters::parse('it=nonsense'), 'feed/1', 1000);
    }

    private function refusal(string $parameters, ?string $stream): string
    {
        try {
            StreamQuery::fromParameters(RawParameters::parse($parameters), $stream, 1000);
        } catch (InvalidStreamException $exception) {
            return $exception->getMessage();
        }

        self::fail('The query must be refused.');
    }
}
