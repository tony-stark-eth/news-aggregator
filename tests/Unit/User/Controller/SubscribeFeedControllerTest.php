<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Controller;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\User\Controller\SubscribeFeedController;
use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversNothing]
final class SubscribeFeedControllerTest extends TestCase
{
    private ControllerHelper&Stub $helper;

    private ApiTokenRepositoryInterface&MockObject $tokens;

    private User $user;

    /**
     * @var list<array<string, mixed>>
     */
    private array $renders = [];

    /**
     * @var list<ApiToken>
     */
    private array $saved = [];

    private SubscribeFeedController $controller;

    protected function setUp(): void
    {
        $this->helper = $this->createStub(ControllerHelper::class);
        $this->tokens = $this->createMock(ApiTokenRepositoryInterface::class);
        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $categories->method('findBySlug')->willReturnCallback(
            static fn (string $slug): ?Category => $slug === 'tech' ? new Category('Tech', 'tech', 1, '#3B82F6') : null,
        );
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(
            static fn (string $route, array $parameters = [], int $type = UrlGeneratorInterface::ABSOLUTE_PATH): string => \sprintf(
                '%s/%s?%s',
                $type === UrlGeneratorInterface::ABSOLUTE_URL ? 'https://news.example' : '',
                $route,
                http_build_query($parameters),
            ),
        );
        $this->user = new User('subscribe@example.com', 'x');
        $rendered = new Response('urls');
        $this->helper->method('render')->willReturnCallback(function (string $view, array $parameters) use ($rendered): Response {
            self::assertSame('api_token/_subscribe.html.twig', $view);
            /** @var array<string, mixed> $parameters */
            $this->renders[] = $parameters;

            return $rendered;
        });

        $this->controller = new SubscribeFeedController(
            $this->helper,
            $this->tokens,
            $categories,
            $urls,
            new MockClock(new \DateTimeImmutable('2026-12-03 11:00:00')),
        );
    }

    public function testAGuestGoesToTheLogin(): void
    {
        $this->helper->method('getUser')->willReturn(null);
        $this->tokens->expects(self::never())->method('save');

        $response = ($this->controller)($this->request('token', []));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_login?', $response->getTargetUrl());
    }

    public function testTheCategoryViewGetsATokenNamedAfterItAndBothUrls(): void
    {
        $this->signIn();
        $this->expectSaves(1);

        $response = ($this->controller)($this->request('token', [
            'feed' => 'articles',
            'category' => 'tech',
        ]));

        self::assertSame('urls', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $token = $this->issuedToken();
        self::assertSame('Feed: Tech', $this->saved[0]->getName());
        self::assertSame($this->user, $this->saved[0]->getUser());
        self::assertSame('2026-12-03 11:00', $this->saved[0]->getCreatedAt()->format('Y-m-d H:i'));
        self::assertSame([
            'view' => 'Tech',
            'name' => 'Feed: Tech',
            'atomUrl' => 'https://news.example/app_feed_articles?format=atom&category=tech&access_token=' . $token,
            'jsonUrl' => 'https://news.example/app_feed_articles?format=json&category=tech&access_token=' . $token,
        ], $this->renders[0]);
    }

    public function testTheBookmarkViewIgnoresTheCategory(): void
    {
        $this->signIn();
        $this->expectSaves(1);

        ($this->controller)($this->request('token', [
            'feed' => 'bookmarks',
            'category' => 'no-such-category',
        ]));

        $token = $this->issuedToken();
        self::assertSame('Feed: Bookmarks', $this->renders[0]['name']);
        self::assertSame('https://news.example/app_feed_bookmarks?format=atom&access_token=' . $token, $this->renders[0]['atomUrl']);
        self::assertSame('https://news.example/app_feed_bookmarks?format=json&access_token=' . $token, $this->renders[0]['jsonUrl']);
    }

    public function testWithoutACategoryItIsTheWholeFeedAndAFormTokenWorks(): void
    {
        $this->signIn();
        $this->expectSaves(1);

        $request = new Request(request: [
            '_token' => 'token',
        ]);
        ($this->controller)($request);

        self::assertSame('Feed: All articles', $this->renders[0]['name']);
        self::assertSame('https://news.example/app_feed_articles?format=atom&access_token=' . $this->issuedToken(), $this->renders[0]['atomUrl']);
    }

    public function testAlertMatchesAndDigestsGetOnlyAnAtomUrl(): void
    {
        $this->signIn();
        $this->expectSaves(2);

        ($this->controller)($this->request('token', [
            'feed' => 'alerts',
            'category' => 'tech',
        ]));
        ($this->controller)($this->request('token', [
            'feed' => 'digests',
        ]));

        self::assertSame('Feed: Alert matches', $this->saved[0]->getName());
        self::assertSame('Alert matches', $this->renders[0]['view']);
        self::assertSame('https://news.example/app_feed_alerts?access_token=' . $this->issuedToken(), $this->renders[0]['atomUrl']);
        self::assertNull($this->renders[0]['jsonUrl']);
        self::assertSame('Feed: Digests', $this->saved[1]->getName());
        $digestUrl = $this->renders[1]['atomUrl'] ?? null;
        self::assertIsString($digestUrl);
        self::assertMatchesRegularExpression('#^https://news\.example/app_feed_digests\?access_token=na_[0-9a-f]{40}$#', $digestUrl);
        self::assertNull($this->renders[1]['jsonUrl']);
    }

    public function testAForgedRequestOrAnUnknownCategoryIssuesNothing(): void
    {
        $this->signIn();
        $this->tokens->expects(self::never())->method('save');

        $forged = ($this->controller)($this->request('wrong', [
            'feed' => 'articles',
        ]));
        $unknown = ($this->controller)($this->request('token', [
            'feed' => 'articles',
            'category' => 'no-such-category',
        ]));

        self::assertSame(Response::HTTP_FORBIDDEN, $forged->getStatusCode());
        self::assertSame('Invalid CSRF token.', $forged->getContent());
        self::assertSame(Response::HTTP_NOT_FOUND, $unknown->getStatusCode());
        self::assertSame('Unknown category "no-such-category".', $unknown->getContent());
        self::assertSame([], $this->renders);
    }

    private function signIn(): void
    {
        $this->helper->method('getUser')->willReturn($this->user);
        $this->helper->method('isCsrfTokenValid')->willReturnCallback(
            static fn (string $id, ?string $token): bool => $id === 'subscribe_feed' && $token === 'token',
        );
    }

    private function expectSaves(int $count): void
    {
        $this->tokens->expects(self::exactly($count))->method('save')->willReturnCallback(function (ApiToken $apiToken, bool $flush): void {
            self::assertTrue($flush);
            $this->saved[] = $apiToken;
        });
    }

    /**
     * The token is only in the URLs; its hash is what the entity keeps.
     */
    private function issuedToken(): string
    {
        $url = $this->renders[0]['atomUrl'] ?? null;
        self::assertIsString($url);
        self::assertSame(1, preg_match('/access_token=(na_[0-9a-f]{40})$/', $url, $match));
        self::assertSame(ApiToken::hash($match[1]), $this->saved[0]->getTokenHash());

        return $match[1];
    }

    /**
     * @param array<string, string> $parameters
     */
    private function request(string $csrf, array $parameters): Request
    {
        $request = new Request(request: $parameters);
        $request->headers->set('HX-Request', 'true');
        $request->headers->set('X-CSRF-Token', $csrf);

        return $request;
    }
}
