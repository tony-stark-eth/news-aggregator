<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Controller;

use App\User\Controller\ConnectReaderAppController;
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
final class ConnectReaderAppControllerTest extends TestCase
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

    private ConnectReaderAppController $controller;

    protected function setUp(): void
    {
        $this->helper = $this->createStub(ControllerHelper::class);
        $this->tokens = $this->createMock(ApiTokenRepositoryInterface::class);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(
            static fn (string $route, array $parameters = [], int $type = UrlGeneratorInterface::ABSOLUTE_PATH): string => \sprintf(
                '%s/%s',
                $type === UrlGeneratorInterface::ABSOLUTE_URL ? 'https://news.example' : '',
                $route,
            ),
        );
        $this->user = new User('Reader@Example.com', 'x');
        $rendered = new Response('sign-in');
        $this->helper->method('render')->willReturnCallback(function (string $view, array $parameters) use ($rendered): Response {
            self::assertSame('api_token/_connect_reader_app.html.twig', $view);
            /** @var array<string, mixed> $parameters */
            $this->renders[] = $parameters;

            return $rendered;
        });

        $this->controller = new ConnectReaderAppController(
            $this->helper,
            $this->tokens,
            $urls,
            new MockClock(new \DateTimeImmutable('2026-12-03 12:00:00')),
        );
    }

    public function testAGuestGoesToTheLogin(): void
    {
        $this->helper->method('getUser')->willReturn(null);
        $this->tokens->expects(self::never())->method('save');

        $response = ($this->controller)($this->request('token'));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_login', $response->getTargetUrl());
    }

    public function testAForgedRequestIssuesNothing(): void
    {
        $this->signIn();
        $this->tokens->expects(self::never())->method('save');

        $response = ($this->controller)($this->request('wrong'));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('Invalid CSRF token.', $response->getContent());
        self::assertSame([], $this->renders);
    }

    public function testItIssuesAReaderAppTokenAndShowsTheSignIn(): void
    {
        $this->signIn();
        $this->expectOneSave();

        $response = ($this->controller)($this->request('token'));

        self::assertSame('sign-in', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('Reader app', $this->saved[0]->getName());
        self::assertSame($this->user, $this->saved[0]->getUser());
        self::assertSame('2026-12-03 12:00', $this->saved[0]->getCreatedAt()->format('Y-m-d H:i'));

        $render = $this->renders[0];
        $password = $render['password'] ?? null;
        self::assertIsString($password);
        self::assertMatchesRegularExpression('/^na_[0-9a-f]{40}$/', $password);
        self::assertSame(ApiToken::hash($password), $this->saved[0]->getTokenHash());
        self::assertSame(md5('Reader@Example.com:' . $password), $this->saved[0]->getFeverKey());
        self::assertSame([
            'name' => 'Reader app',
            'url' => 'https://news.example/app_fever',
            'googleReaderUrl' => 'https://news.example/greader',
            'userName' => 'Reader@Example.com',
            'password' => $password,
        ], $render);
    }

    public function testAFormTokenWorksToo(): void
    {
        $this->signIn();
        $this->expectOneSave();

        ($this->controller)(Request::create('https://news.example/base/api-tokens/connect-reader-app', 'POST', [
            '_token' => 'token',
        ], server: [
            'SCRIPT_FILENAME' => '/app/public/base/index.php',
            'SCRIPT_NAME' => '/base/index.php',
        ]));

        self::assertSame('Reader app', $this->renders[0]['name']);
        self::assertSame('https://news.example/base/greader', $this->renders[0]['googleReaderUrl'], 'the Google Reader URL keeps the base path');
    }

    private function signIn(): void
    {
        $this->helper->method('getUser')->willReturn($this->user);
        $this->helper->method('isCsrfTokenValid')->willReturnCallback(
            static fn (string $id, ?string $token): bool => $id === 'connect_reader_app' && $token === 'token',
        );
    }

    private function expectOneSave(): void
    {
        $this->tokens->expects(self::once())->method('save')->willReturnCallback(function (ApiToken $apiToken, bool $flush): void {
            self::assertTrue($flush);
            $this->saved[] = $apiToken;
        });
    }

    private function request(string $csrf): Request
    {
        $request = Request::create('https://news.example/api-tokens/connect-reader-app', 'POST');
        $request->headers->set('HX-Request', 'true');
        $request->headers->set('X-CSRF-Token', $csrf);

        return $request;
    }
}
