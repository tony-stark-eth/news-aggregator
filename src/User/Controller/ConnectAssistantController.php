<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\User\Entity\ApiToken;
use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * "Connect an assistant" on /api-tokens (docs/todo/package-13-mcp-server.md, step 4): issues a token named "MCP" and
 * answers htmx with the MCP URL and copy-ready configs for Claude Code and Claude Desktop, shown once like the
 * Subscribe menu. Tokens are stored as hashes, so an existing one cannot fill in a config.
 */
final readonly class ConnectAssistantController
{
    public const string TOKEN_NAME = 'MCP';

    /**
     * The name the assistant lists the server under.
     */
    public const string SERVER_NAME = 'news';

    public function __construct(
        private ControllerHelper $controller,
        private ApiTokenRepositoryInterface $apiTokenRepository,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api-tokens/connect-assistant', name: 'app_api_tokens_connect_assistant', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $token = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('connect_assistant', $token)) {
            return new Response('Invalid CSRF token.', Response::HTTP_FORBIDDEN);
        }

        $issued = ApiToken::issue($user, self::TOKEN_NAME, $this->clock->now());
        $this->apiTokenRepository->save($issued->apiToken, flush: true);
        $url = $this->urlGenerator->generate('_mcp_endpoint_default', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $response = $this->controller->render('api_token/_connect_assistant.html.twig', [
            'name' => $issued->apiToken->getName(),
            'url' => $url,
            'token' => $issued->token,
            'claudeCode' => \sprintf(
                'claude mcp add --transport http %s %s --header "Authorization: Bearer %s"',
                self::SERVER_NAME,
                $url,
                $issued->token,
            ),
            'claudeDesktop' => json_encode([
                'mcpServers' => [
                    self::SERVER_NAME => [
                        'command' => 'npx',
                        'args' => ['-y', 'mcp-remote', $url, '--header', 'Authorization:Bearer ${NEWS_TOKEN}'],
                        'env' => [
                            'NEWS_TOKEN' => $issued->token,
                        ],
                    ],
                ],
            ], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
