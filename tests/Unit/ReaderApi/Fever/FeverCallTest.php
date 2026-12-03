<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Fever;

use App\ReaderApi\Fever\FeverCall;
use App\ReaderApi\Fever\FeverMark;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(FeverCall::class)]
#[CoversClass(FeverMark::class)]
final class FeverCallTest extends TestCase
{
    public function testAPlainCallAsksForNothing(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api'));

        self::assertSame([], $call->flags);
        self::assertNull($call->sinceId);
        self::assertNull($call->maxId);
        self::assertSame([], $call->withIds);
        self::assertNull($call->mark);
        self::assertFalse($call->wants('items'));
    }

    public function testItReadsEveryFlagInTheQueryString(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api&links&groups&saved_item_ids&feeds&favicons&items&unread_item_ids&hot'));

        self::assertSame(['groups', 'feeds', 'favicons', 'items', 'links', 'unread_item_ids', 'saved_item_ids'], $call->flags);
        self::assertTrue($call->wants('groups'));
        self::assertFalse($call->wants('hot'));
    }

    public function testTheFlagsAreAList(): void
    {
        self::assertSame(['feeds', 'items'], FeverCall::fromRequest(Request::create('/fever/?api&items&feeds'))->flags);
    }

    public function testFlagsInThePostBodyDoNotCount(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api', 'POST', [
            'items' => '',
        ]));

        self::assertSame([], $call->flags);
    }

    public function testItReadsThePaging(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api&items&since_id=12&max_id=0'));

        self::assertSame(12, $call->sinceId);
        self::assertSame(0, $call->maxId);
    }

    public function testANegativeIdCountsAsZero(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api&items&since_id=-5&max_id=-1'));

        self::assertSame(0, $call->sinceId);
        self::assertSame(0, $call->maxId);
    }

    public function testWithIdsKeepsTheOrderAndDropsRepeatsAndJunk(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api&items&with_ids=7,3,x,7,,-2,0,12'));

        self::assertSame([7, 3, 12], $call->withIds);
    }

    public function testWithIdsStopsAtFifty(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api&items&with_ids=' . implode(',', range(1, 51))));

        self::assertSame(range(1, 50), $call->withIds);
    }

    public function testAMarkIsReadFromThePostBody(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api', 'POST', [
            'mark' => 'group',
            'as' => 'read',
            'id' => '4',
            'before' => '1764752400',
        ]));

        self::assertEquals(new FeverMark('group', 'read', 4, 1764752400), $call->mark);
    }

    public function testAMarkInTheQueryStringWorksToo(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api&mark=item&as=saved&id=9', 'POST', [
            'as' => ' unsaved ',
        ]));

        self::assertEquals(new FeverMark('item', 'unsaved', 9), $call->mark, 'the body wins, trimmed');
    }

    public function testAMarkWithoutFieldsHasDefaults(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api', 'POST', [
            'mark' => 'item',
            'id' => ['1'],
        ]));

        self::assertEquals(new FeverMark('item', '', 0), $call->mark);
    }

    public function testAnEmptyMarkIsNoMark(): void
    {
        $call = FeverCall::fromRequest(Request::create('/fever/?api', 'POST', [
            'mark' => '  ',
            'as' => 'read',
            'id' => '4',
        ]));

        self::assertNull($call->mark);
    }
}
