<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\StreamId;
use App\ReaderApi\GoogleReader\StreamType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StreamId::class)]
final class StreamIdTest extends TestCase
{
    /**
     * @return iterable<string, array{string, StreamType, ?int, ?string}>
     */
    public static function streams(): iterable
    {
        yield 'reading list' => ['user/-/state/com.google/reading-list', StreamType::ReadingList, null, null];
        yield 'read' => ['user/-/state/com.google/read', StreamType::Read, null, null];
        yield 'starred' => ['user/-/state/com.google/starred', StreamType::Starred, null, null];
        yield 'named user' => ['user/1234/state/com.google/starred', StreamType::Starred, null, null];
        yield 'feed' => ['feed/42', StreamType::Feed, 42, null];
        yield 'label' => ['user/-/label/Tech News', StreamType::Label, null, 'Tech News'];
        yield 'label of a named user' => ['user/7/label/Über/Sport', StreamType::Label, null, 'Über/Sport'];
        yield 'label over two lines' => ["user/-/label/A\nB", StreamType::Label, null, "A\nB"];
    }

    #[DataProvider('streams')]
    public function testItParsesTheKnownStreams(string $value, StreamType $type, ?int $feedId, ?string $label): void
    {
        $stream = StreamId::parse($value);

        self::assertInstanceOf(StreamId::class, $stream);
        self::assertSame($type, $stream->type);
        self::assertSame($feedId, $stream->feedId);
        self::assertSame($label, $stream->label);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownStreams(): iterable
    {
        yield 'empty' => [''];
        yield 'feed zero' => ['feed/0'];
        yield 'feed with a prefix' => ['xfeed/4'];
        yield 'feed by url' => ['feed/https://example.com/feed.xml'];
        yield 'feed with a newline' => ["feed/4\n"];
        yield 'feed too long' => ['feed/1234567890123456789'];
        yield 'empty label' => ['user/-/label/'];
        yield 'other state' => ['user/-/state/com.google/fresh'];
        yield 'state with a suffix' => ['user/-/state/com.google/read/x'];
        yield 'state with a newline' => ["user/-/state/com.google/read\n"];
        yield 'state with a prefix' => ['x/user/-/state/com.google/read'];
        yield 'label with a prefix' => ['x/user/-/label/Tech'];
        yield 'user name' => ['user/me/state/com.google/read'];
        yield 'user name in a label' => ['user/me/label/Tech'];
        yield 'user id too long' => ['user/1234567890123456789/state/com.google/read'];
        yield 'other dot' => ['user/-/state/comxgoogle/read'];
    }

    #[DataProvider('unknownStreams')]
    public function testUnknownStreamsAreNull(string $value): void
    {
        self::assertNull(StreamId::parse($value));
    }

    public function testItWritesFeedAndLabelIds(): void
    {
        self::assertSame('feed/9', StreamId::feed(9));
        self::assertSame('user/-/label/Tech', StreamId::label('Tech'));
        self::assertSame(StreamType::Feed, StreamId::parse(StreamId::feed(9))?->type);
    }
}
