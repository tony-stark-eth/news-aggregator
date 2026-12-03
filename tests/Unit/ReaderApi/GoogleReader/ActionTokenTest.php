<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\ActionToken;
use App\User\Entity\ApiToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActionToken::class)]
final class ActionTokenTest extends TestCase
{
    public function testItIsFiftySevenHexCharactersDerivedFromTheTokenHashAndTheSecret(): void
    {
        $token = 'na_' . str_repeat('a', 40);
        $actionToken = new ActionToken('secret');

        self::assertSame(
            substr(hash_hmac('sha256', 'greader-action:' . ApiToken::hash($token), 'secret'), 0, 57),
            $actionToken->for($token),
        );
        self::assertMatchesRegularExpression('/^[0-9a-f]{57}$/D', $actionToken->for($token));
        self::assertSame($actionToken->for($token), new ActionToken('secret')->for($token), 'stable');
        self::assertNotSame($actionToken->for($token), $actionToken->for('na_' . str_repeat('b', 40)));
        self::assertNotSame($actionToken->for($token), new ActionToken('other')->for($token));
    }
}
