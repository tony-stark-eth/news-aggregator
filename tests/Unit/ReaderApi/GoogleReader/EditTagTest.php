<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\EditTag;
use App\ReaderApi\GoogleReader\RawParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditTag::class)]
final class EditTagTest extends TestCase
{
    public function testItemIdsInEveryFormAreReadOnceEach(): void
    {
        $edit = $this->edit('i=tag%3Agoogle.com%2C2005%3Areader%2Fitem%2F000000000000002a&i=7&i=000000000000000b&i=42&i=nonsense&i=0&i=&a=user/-/state/com.google/read');

        self::assertSame([42, 7, 11], $edit->itemIds);
    }

    /**
     * @return iterable<string, array{string, bool|null, bool|null}>
     */
    public static function tags(): iterable
    {
        yield 'read' => ['a=user/-/state/com.google/read', true, null];
        yield 'unread' => ['r=user/-/state/com.google/read', false, null];
        yield 'starred' => ['a=user/-/state/com.google/starred', null, true];
        yield 'unstarred' => ['r=user/-/state/com.google/starred', null, false];
        yield 'kept unread' => ['a=user/-/state/com.google/kept-unread', false, null];
        yield 'kept unread removed' => ['r=user/-/state/com.google/kept-unread', null, null];
        yield 'with the user id' => ['a=user/1234/state/com.google/read&a=user/1234/state/com.google/starred', true, true];
        yield 'both at once' => ['a=user/-/state/com.google/read&r=user/-/state/com.google/starred', true, false];
        yield 'an addition wins' => ['a=user/-/state/com.google/read&r=user/-/state/com.google/read', true, null];
        yield 'the last addition wins' => ['a=user/-/state/com.google/read&a=user/-/state/com.google/kept-unread', false, null];
        yield 'labels are ignored' => ['a=user/-/label/Tech&r=user/-/label/Sport', null, null];
        yield 'tracking is ignored' => ['a=user/-/state/com.google/tracking-item-link-used&a=user/-/state/com.google/tracking-body-link-used', null, null];
        yield 'another user name' => ['a=user/me/state/com.google/read', null, null];
        yield 'a prefix' => ['a=user/-/state/com.google/read-later', null, null];
        yield 'a suffix' => ['a=xuser/-/state/com.google/read', null, null];
        yield 'a trailing line break' => ['a=user/-/state/com.google/read%0A', null, null];
        yield 'a dot is a dot' => ['a=user/-/state/comxgoogle/read', null, null];
        yield 'a long user id' => ['a=user/1234567890123456789/state/com.google/read', null, null];
    }

    #[DataProvider('tags')]
    public function testTheStatesOfTheTags(string $tags, ?bool $read, ?bool $starred): void
    {
        $edit = $this->edit('i=1&' . $tags);

        self::assertSame($read, $edit->read);
        self::assertSame($starred, $edit->starred);
        self::assertSame($read === null && $starred === null, $edit->changesNothing());
    }

    public function testWithoutItemsNothingChanges(): void
    {
        $edit = $this->edit('i=nonsense&a=user/-/state/com.google/read');

        self::assertSame([], $edit->itemIds);
        self::assertTrue($edit->read);
        self::assertTrue($edit->changesNothing());
        self::assertFalse($this->edit('i=1&r=user/-/state/com.google/starred')->changesNothing());
    }

    private function edit(string $form): EditTag
    {
        return EditTag::fromParameters(RawParameters::parse($form));
    }
}
