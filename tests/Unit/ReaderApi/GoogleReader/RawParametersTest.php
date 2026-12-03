<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\GoogleReader;

use App\ReaderApi\GoogleReader\RawParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(RawParameters::class)]
final class RawParametersTest extends TestCase
{
    public function testRepeatedParametersAreAllKept(): void
    {
        $parameters = RawParameters::parse('i=1&i=2&i[]=3&s=feed%2F4&xt=user%2F-%2Fstate%2Fcom.google%2Fread&n=');

        self::assertSame(['1', '2', '3'], $parameters->all('i'));
        self::assertSame('1', $parameters->first('i'));
        self::assertSame(['feed/4'], $parameters->all('s'));
        self::assertSame(['user/-/state/com.google/read'], $parameters->all('xt'));
        self::assertSame('', $parameters->first('n'));
        self::assertSame([], $parameters->all('c'));
        self::assertNull($parameters->first('c'));
    }

    public function testFormEncodingIsDecoded(): void
    {
        $parameters = RawParameters::parse('Email=me%40example.com&Passwd=na_1+2&flag&a%5B%5D=x&=lost&&k=a=b', 'Email=other');

        self::assertSame(['me@example.com', 'other'], $parameters->all('Email'));
        self::assertSame('na_1 2', $parameters->first('Passwd'));
        self::assertSame([''], $parameters->all('flag'), 'a name without a value');
        self::assertSame(['x'], $parameters->all('a'), 'an encoded [] is stripped too');
        self::assertSame(['a=b'], $parameters->all('k'));
        self::assertSame([], $parameters->all(''));
        self::assertSame([], RawParameters::parse('')->all(''));
    }

    public function testOnlyATrailingPairOfBracketsIsStripped(): void
    {
        $parameters = RawParameters::parse('a[b]=1&c[]x=2&[]=3');

        self::assertSame(['1'], $parameters->all('a[b]'));
        self::assertSame(['2'], $parameters->all('c[]x'));
        self::assertSame([], $parameters->all(''));
        self::assertSame([], $parameters->all('[]'));
    }

    public function testARequestJoinsTheQueryStringAndTheRawFormBody(): void
    {
        $request = Request::create('https://news.example/greader/reader/api/0/stream/items/contents?i=1&i=2&output=json', 'POST', server: [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], content: 'i=3&i=4&T=token');

        $parameters = RawParameters::fromRequest($request);

        self::assertSame(['1', '2', '3', '4'], $parameters->all('i'));
        self::assertSame('json', $parameters->first('output'));
        self::assertSame('token', $parameters->first('T'));
    }

    public function testABodyWithoutContentTypeIsReadAsAForm(): void
    {
        $request = Request::create('https://news.example/greader/accounts/ClientLogin', 'POST', content: 'Email=me%40example.com&Passwd=na_x');
        $request->headers->remove('Content-Type');

        self::assertSame('me@example.com', RawParameters::fromRequest($request)->first('Email'));
    }

    public function testWithoutARawFormBodyTheParsedBodyIsUsed(): void
    {
        $request = Request::create('https://news.example/greader/reader/api/0/stream/items/contents?i=1', 'POST', [
            'i' => ['2', ['nested'], 3, '4'],
            'T' => 'token',
            'n' => 5,
            'x' => [['nested'], 'only'],
            7 => 'seven',
        ]);

        $parameters = RawParameters::fromRequest($request);

        self::assertSame(['1', '2', '4'], $parameters->all('i'));
        self::assertSame('token', $parameters->first('T'));
        self::assertSame([], $parameters->all('n'), 'only strings come from a form');
        self::assertSame(['seven'], $parameters->all('7'));
        self::assertSame('only', $parameters->first('x'), 'the first string, whatever came before it');
    }

    public function testAJsonBodyIsNotReadAsAForm(): void
    {
        $request = Request::create('https://news.example/greader/reader/api/0/stream/items/contents?i=1', 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: 'i=2');

        self::assertSame(['1'], RawParameters::fromRequest($request)->all('i'));
    }

    public function testAGetRequestReadsTheQueryString(): void
    {
        $request = Request::create('https://news.example/greader/reader/api/0/stream/items/ids?s=feed%2F1&xt=a&xt=b');

        $parameters = RawParameters::fromRequest($request);

        self::assertSame('feed/1', $parameters->first('s'));
        self::assertSame(['a', 'b'], $parameters->all('xt'));
    }
}
