<?php

declare(strict_types=1);

namespace App\Tests\Unit\ReaderApi\Controller;

use App\Article\Repository\ArticleRepositoryInterface;
use App\ReaderApi\Controller\FeverController;
use App\ReaderApi\Fever\FeverApi;
use App\ReaderApi\Fever\FeverFeeds;
use App\ReaderApi\Fever\FeverItemHtml;
use App\ReaderApi\Fever\FeverItems;
use App\ReaderApi\Fever\FeverMarker;
use App\ReaderApi\Repository\ReaderArticleRepositoryInterface;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserArticleBookmarkRepositoryInterface;
use App\User\Repository\UserArticleReadRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversNothing]
final class FeverControllerTest extends TestCase
{
    private ControllerHelper&Stub $helper;

    private FeverController $controller;

    protected function setUp(): void
    {
        $this->helper = $this->createStub(ControllerHelper::class);
        $clock = new MockClock(new \DateTimeImmutable('@1796288400'));
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $reader = $this->createStub(ReaderArticleRepositoryInterface::class);
        $reads = $this->createStub(UserArticleReadRepositoryInterface::class);
        $bookmarks = $this->createStub(UserArticleBookmarkRepositoryInterface::class);
        $sources = $this->createStub(SourceRepositoryInterface::class);

        $this->controller = new FeverController($this->helper, new FeverApi(
            new FeverFeeds($this->createStub(CategoryRepositoryInterface::class), $sources),
            new FeverItems($reader, $articles, $reads, $bookmarks, new FeverItemHtml(new HtmlSanitizer(new HtmlSanitizerConfig()))),
            new FeverMarker($articles, $reader, $reads, $bookmarks, $clock),
            $sources,
            $clock,
        ));
    }

    public function testWithoutAUserTheAnswerIsAuthZero(): void
    {
        $this->helper->method('getUser')->willReturn(null);

        $response = ($this->controller)(Request::create('/fever/?api'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('{"api_version":3,"auth":0}', $response->getContent());
    }

    public function testAUserWithoutTheAdminRoleGetsAuthZero(): void
    {
        $this->helper->method('getUser')->willReturn(new User('reader@example.com', 'x'));
        $this->helper->method('isGranted')->willReturn(false);

        self::assertSame('{"api_version":3,"auth":0}', ($this->controller)(Request::create('/fever/?api'))->getContent());
    }

    public function testACallWithoutApiIsABadRequest(): void
    {
        $this->signIn();

        $response = ($this->controller)(Request::create('/fever/?items'));

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testASignedInCallIsAnswered(): void
    {
        $this->signIn();

        $response = ($this->controller)(Request::create('/fever/?api&favicons'));

        self::assertSame('{"api_version":3,"auth":1,"last_refreshed_on_time":1796288400,"favicons":[]}', $response->getContent());
    }

    private function signIn(): void
    {
        $this->helper->method('getUser')->willReturn(new User('reader@example.com', 'x'));
        $this->helper->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => $attribute === 'ROLE_ADMIN');
    }
}
