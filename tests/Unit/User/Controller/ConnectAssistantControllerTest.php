<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Controller;

use App\User\Controller\ConnectAssistantController;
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
final class ConnectAssistantControllerTest extends TestCase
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

    private ConnectAssistantController $controller;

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
        $this->user = new User('assistant@example.com', 'x');
        $rendered = new Response('setup');
        $this->helper->method('render')->willReturnCallback(function (string $view, array $parameters) use ($rendered): Response {
            self::assertSame('api_token/_connect_assistant.html.twig', $view);
            /** @var array<string, mixed> $parameters */
            $this->renders[] = $parameters;

            return $rendered;
        });

        $this->controller = new ConnectAssistantController(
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

    public function testItIssuesAnMcpTokenAndRendersTheConfigsWithIt(): void
    {
        $this->signIn();
        $this->expectOneSave();

        $response = ($this->controller)($this->request('token'));

        self::assertSame('setup', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertCount(1, $this->saved);
        self::assertSame('MCP', $this->saved[0]->getName());
        self::assertSame($this->user, $this->saved[0]->getUser());
        self::assertSame('2026-12-03 12:00', $this->saved[0]->getCreatedAt()->format('Y-m-d H:i'));

        $render = $this->renders[0];
        $token = $render['token'] ?? null;
        self::assertIsString($token);
        self::assertMatchesRegularExpression('/^na_[0-9a-f]{40}$/', $token);
        self::assertSame(ApiToken::hash($token), $this->saved[0]->getTokenHash());
        self::assertSame('MCP', $render['name']);
        self::assertSame('https://news.example/_mcp_endpoint_default', $render['url']);
        self::assertSame(
            'claude mcp add --transport http news https://news.example/_mcp_endpoint_default --header "Authorization: Bearer ' . $token . '"',
            $render['claudeCode'],
        );
        $desktop = <<<JSON
            {
                "mcpServers": {
                    "news": {
                        "command": "npx",
                        "args": [
                            "-y",
                            "mcp-remote",
                            "https://news.example/_mcp_endpoint_default",
                            "--header",
                            "Authorization:Bearer \${NEWS_TOKEN}"
                        ],
                        "env": {
                            "NEWS_TOKEN": "{$token}"
                        }
                    }
                }
            }
            JSON;
        self::assertSame($desktop, $render['claudeDesktop']);
    }

    public function testAFormTokenWorksToo(): void
    {
        $this->signIn();
        $this->expectOneSave();

        ($this->controller)(new Request(request: [
            '_token' => 'token',
        ]));

        self::assertSame('MCP', $this->renders[0]['name']);
    }

    private function signIn(): void
    {
        $this->helper->method('getUser')->willReturn($this->user);
        $this->helper->method('isCsrfTokenValid')->willReturnCallback(
            static fn (string $id, ?string $token): bool => $id === 'connect_assistant' && $token === 'token',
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
        $request = new Request();
        $request->headers->set('HX-Request', 'true');
        $request->headers->set('X-CSRF-Token', $csrf);

        return $request;
    }
}
