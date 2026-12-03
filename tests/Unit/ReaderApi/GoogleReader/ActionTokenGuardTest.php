<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\ActionToken;
use App\ReaderApi\GoogleReader\ActionTokenGuard;
use App\ReaderApi\GoogleReader\GoogleLoginExtractor;
use App\ReaderApi\GoogleReader\RawParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(ActionTokenGuard::class)]
final class ActionTokenGuardTest extends TestCase
{
    private const string TOKEN = 'na_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private ActionTokenGuard $guard;

    private string $actionToken;

    protected function setUp(): void
    {
        $actionToken = new ActionToken('secret');
        $this->guard = new ActionTokenGuard(new GoogleLoginExtractor(), $actionToken);
        $this->actionToken = $actionToken->for(self::TOKEN);
    }

    public function testTheTokenOfTheSameApiTokenPasses(): void
    {
        self::assertNull($this->guard->reject($this->request(self::TOKEN), RawParameters::parse('T=' . $this->actionToken)));
    }

    public function testATrailingLineBreakAsReadYouSendsItPasses(): void
    {
        self::assertNull($this->guard->reject($this->request(self::TOKEN), RawParameters::parse('T=' . $this->actionToken . '%0A')));
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function rejected(): iterable
    {
        yield 'no T' => [self::TOKEN, 'i=1'];
        yield 'an empty T' => [self::TOKEN, 'T='];
        yield 'a wrong T' => [self::TOKEN, 'T=' . str_repeat('0', 57)];
        yield 'the T of another API token' => ['na_' . str_repeat('b', 40), 'T=' . new ActionToken('secret')->for(self::TOKEN)];
        yield 'no Authorization header' => [null, 'T=' . new ActionToken('secret')->for(self::TOKEN)];
    }

    #[DataProvider('rejected')]
    public function testAMissingOrWrongTokenIsUnauthorizedWithTheBadTokenHeader(?string $accessToken, string $form): void
    {
        $response = $this->guard->reject($this->request($accessToken), RawParameters::parse($form));

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Unauthorized', $response->getContent());
        self::assertSame('true', $response->headers->get('X-Reader-Google-Bad-Token'));
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
    }

    private function request(?string $accessToken): Request
    {
        return Request::create('https://news.example/greader/reader/api/0/edit-tag', 'POST', server: $accessToken === null ? [] : [
            'HTTP_AUTHORIZATION' => 'GoogleLogin auth=' . $accessToken,
        ]);
    }
}
