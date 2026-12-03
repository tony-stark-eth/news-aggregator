<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\User\Entity\User;
use App\User\Repository\ApiTokenRepositoryInterface;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversNothing]
final class ApiTokensPageTest extends WebTestCase
{
    public function testATokenIsShownOnceReadsTheFeedAndStopsWhenRevoked(): void
    {
        [$client, $user] = $this->loggedInClient();
        $tokens = self::getContainer()->get(ApiTokenRepositoryInterface::class);
        foreach ($tokens->findByUser($user) as $apiToken) {
            $tokens->remove($apiToken, flush: true);
        }

        $crawler = $client->request('GET', '/api-tokens');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-empty-state]', 'No API tokens yet.');

        $client->submit($crawler->filter('[data-api-token-form]')->form([
            'name' => 'Functional reader',
        ]));
        self::assertResponseRedirects('/api-tokens');
        $crawler = $client->followRedirect();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        $token = $crawler->filter('[data-api-token-value]')->attr('value');
        self::assertIsString($token);
        self::assertMatchesRegularExpression('/^na_[0-9a-f]{40}$/', $token);
        self::assertSelectorTextContains('[data-api-tokens] [data-cell="primary"]', 'Functional reader');
        self::assertSelectorTextContains('[data-api-tokens] td[data-label="Token"]', substr($token, 0, 10));
        self::assertSelectorNotExists('.toast .alert');

        $client->request('GET', '/api-tokens');
        self::assertSelectorNotExists('[data-api-token-issued]');

        $feed = $this->createClientlessFeedRequest($client, '/feeds/articles.json?limit=2&access_token=' . $token);
        self::assertSame(200, $feed['status']);
        self::assertSame('application/feed+json', $feed['type']);
        self::assertSame('https://jsonfeed.org/version/1.1', $feed['body']['version'] ?? null);
        self::assertIsArray($feed['body']['items'] ?? null);
        self::assertLessThanOrEqual(2, \count($feed['body']['items']));
        self::assertSame(200, $this->createClientlessFeedRequest($client, '/feeds/articles.json', $token)['status']);
        self::assertSame(404, $this->createClientlessFeedRequest($client, '/feeds/articles.json?category=no-such-category', $token)['status']);
        self::assertSame(401, $this->createClientlessFeedRequest($client, '/feeds/articles.json')['status']);
        self::assertSame(401, $this->createClientlessFeedRequest($client, '/feeds/articles.json?access_token=na_wrong')['status']);
        self::assertNotNull($tokens->findByUser($user)[0]->getLastUsedAt());

        $crawler = $client->request('GET', '/api-tokens');
        $id = $crawler->filter('[data-api-token]')->attr('data-api-token');
        $headers = $crawler->filter('[data-api-token] button')->attr('hx-headers');
        self::assertIsString($headers);
        /** @var array{'X-CSRF-Token': string} $decoded */
        $decoded = json_decode($headers, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsString($id);
        $client->request('POST', '/api-tokens/' . $id . '/delete', server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => $decoded['X-CSRF-Token'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame([], $tokens->findByUser($user));
        self::assertSame(401, $this->createClientlessFeedRequest($client, '/feeds/articles.json', $token)['status']);
    }

    public function testConnectAnAssistantIssuesAnMcpTokenThatOpensTheServer(): void
    {
        [$client, $user] = $this->loggedInClient();
        $tokens = self::getContainer()->get(ApiTokenRepositoryInterface::class);
        $before = \count($tokens->findByUser($user));

        $crawler = $client->request('GET', '/api-tokens');
        self::assertSelectorTextContains('[data-connect-assistant] h2', 'Connect an assistant');
        $headers = $crawler->filter('[data-connect-assistant-create]')->attr('hx-headers');
        self::assertIsString($headers);
        /** @var array{'X-CSRF-Token': string} $decoded */
        $decoded = json_decode($headers, true, flags: \JSON_THROW_ON_ERROR);

        $client->request('POST', '/api-tokens/connect-assistant', server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => 'wrong',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertCount($before, $tokens->findByUser($user));

        $crawler = $client->request('POST', '/api-tokens/connect-assistant', server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => $decoded['X-CSRF-Token'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertCount($before + 1, $tokens->findByUser($user));
        $command = $crawler->filter('[data-connect-assistant-claude-code]')->attr('value');
        self::assertIsString($command);
        self::assertSame(1, preg_match('#^claude mcp add --transport http news (\S+/mcp) --header "Authorization: Bearer (na_[0-9a-f]{40})"$#', $command, $match));
        self::assertSame($match[1], $crawler->filter('[data-connect-assistant-url]')->text());
        /** @var array{mcpServers: array{news: array{args: list<string>, env: array{NEWS_TOKEN: string}}}} $desktop */
        $desktop = json_decode($crawler->filter('[data-connect-assistant-claude-desktop]')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($match[2], $desktop['mcpServers']['news']['env']['NEWS_TOKEN']);
        self::assertContains($match[1], $desktop['mcpServers']['news']['args']);

        $client->getCookieJar()->clear();
        $client->request('POST', '/mcp', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $match[2],
        ], content: json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => new \stdClass(),
                'clientInfo' => [
                    'name' => 'phpunit',
                    'version' => '1.0',
                ],
            ],
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertNotNull($client->getResponse()->headers->get('Mcp-Session-Id'));
    }

    public function testReaderAppsGetServerUserNameAndAPasswordThatSignsInOverFever(): void
    {
        [$client, $user] = $this->loggedInClient();
        $tokens = self::getContainer()->get(ApiTokenRepositoryInterface::class);
        $before = \count($tokens->findByUser($user));

        $crawler = $client->request('GET', '/api-tokens');
        self::assertSelectorTextContains('[data-connect-reader-app] h2', 'Reader apps');
        $headers = $crawler->filter('[data-connect-reader-app-create]')->attr('hx-headers');
        self::assertIsString($headers);
        /** @var array{'X-CSRF-Token': string} $decoded */
        $decoded = json_decode($headers, true, flags: \JSON_THROW_ON_ERROR);

        $client->request('POST', '/api-tokens/connect-reader-app', server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => 'wrong',
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertCount($before, $tokens->findByUser($user));

        $crawler = $client->request('POST', '/api-tokens/connect-reader-app', server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_CSRF_TOKEN' => $decoded['X-CSRF-Token'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        self::assertCount($before + 1, $tokens->findByUser($user));
        $fields = [];
        foreach ($crawler->filter('[data-connect-reader-app-field]') as $input) {
            self::assertInstanceOf(\DOMElement::class, $input);
            $fields[$input->getAttribute('data-connect-reader-app-field')] = $input->getAttribute('value');
        }

        self::assertSame(['url', 'greader-url', 'user', 'password'], array_keys($fields));
        self::assertMatchesRegularExpression('#^https?://[^/]+/fever/$#', $fields['url']);
        self::assertMatchesRegularExpression('#^https?://[^/]+/greader$#', $fields['greader-url']);
        self::assertSame($user->getEmail(), $fields['user']);
        self::assertMatchesRegularExpression('/^na_[0-9a-f]{40}$/', $fields['password']);
        self::assertSelectorTextContains('[data-connect-reader-app-issued]', 'Reeder');
        self::assertSelectorTextContains('[data-connect-reader-app-issued]', 'NetNewsWire');
        self::assertCount(4, $crawler->filter('[data-connect-reader-app-issued] button[data-copy]'));

        $client->getCookieJar()->clear();
        $client->request('POST', '/fever/?api', [
            'api_key' => md5($fields['user'] . ':' . $fields['password']),
        ]);
        self::assertResponseIsSuccessful();
        /** @var array{auth?: int} $answer */
        $answer = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(1, $answer['auth'] ?? null);

        $client->request('POST', $fields['greader-url'] . '/accounts/ClientLogin', [
            'Email' => $fields['user'],
            'Passwd' => $fields['password'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Auth=' . $fields['password'] . "\n", (string) $client->getResponse()->getContent());

        foreach ($tokens->findByUser($user) as $apiToken) {
            if ($apiToken->getFeverKey() !== null) {
                $tokens->remove($apiToken, flush: true);
            }
        }
    }

    public function testAnEmptyNameOrAForgedFormIssuesNothing(): void
    {
        [$client, $user] = $this->loggedInClient();
        $tokens = self::getContainer()->get(ApiTokenRepositoryInterface::class);
        $before = \count($tokens->findByUser($user));

        $crawler = $client->request('GET', '/api-tokens');
        $client->submit($crawler->filter('[data-api-token-form]')->form([
            'name' => '   ',
        ]));
        $client->followRedirect();
        self::assertSelectorTextContains('.toast', 'A token needs a name of 1 to 60 characters.');

        $client->request('POST', '/api-tokens', [
            'name' => 'Forged',
            '_token' => 'wrong',
        ]);
        $client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Invalid CSRF token.');
        self::assertCount($before, $tokens->findByUser($user));
    }

    /**
     * A request without the session cookie of the signed-in browser: the feed firewall only knows the token.
     *
     * @return array{status: int, type: ?string, body: array<mixed>}
     */
    private function createClientlessFeedRequest(KernelBrowser $client, string $uri, ?string $bearer = null): array
    {
        $client->getCookieJar()->clear();
        $client->request('GET', $uri, server: $bearer === null ? [] : [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $bearer,
        ]);
        $response = $client->getResponse();
        $body = json_decode((string) $response->getContent(), true);
        /** @var User $user */
        $user = self::getContainer()->get(UserRepositoryInterface::class)->findFirst();
        $client->loginUser($user);

        return [
            'status' => $response->getStatusCode(),
            'type' => $response->headers->get('Content-Type'),
            'body' => \is_array($body) ? $body : [],
        ];
    }

    /**
     * @return array{KernelBrowser, User}
     */
    private function loggedInClient(): array
    {
        $client = self::createClient();

        /** @var UserRepository $repository */
        $repository = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('test@example.com', 'hashed');
            $repository->save($user, flush: true);
        }

        // access_control requires ROLE_ADMIN; a user created by another test may lack it
        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);

        $client->loginUser($user);

        return [$client, $user];
    }
}
