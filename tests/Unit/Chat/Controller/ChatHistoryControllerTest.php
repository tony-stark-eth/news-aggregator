<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Controller;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Controller\ChatHistoryController;
use App\Chat\Service\ArticleChatServiceInterface;
use App\Chat\Service\ChatMarkdownRenderer;
use App\Chat\Store\ConversationMessageStoreInterface;
use App\Chat\ValueObject\ChatSources;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;

#[CoversClass(ChatSources::class)]
#[CoversClass(ChatMarkdownRenderer::class)]
final class ChatHistoryControllerTest extends TestCase
{
    public function testReturnsConversationHistory(): void
    {
        $messages = new MessageBag(
            Message::ofUser('Hello'),
            Message::ofAssistant('Hi there'),
        );

        $chatService = $this->createMock(ArticleChatServiceInterface::class);
        $chatService->expects(self::once())->method('getHistory')
            ->with('conv-1')
            ->willReturn($messages);

        $controller = $this->controller($chatService, $this->createStub(ConversationMessageStoreInterface::class));
        $response = $controller->history('conv-1');

        /** @var array{conversationId: string, messages: list<array{role: string, content: string}>} $data */
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('conv-1', $data['conversationId']);
        self::assertCount(2, $data['messages']);
        self::assertSame('user', $data['messages'][0]['role']);
        self::assertSame('Hello', $data['messages'][0]['content']);
        self::assertSame('assistant', $data['messages'][1]['role']);
        self::assertSame('Hi there', $data['messages'][1]['content']);
    }

    public function testReturnsEmptyHistoryForNewConversation(): void
    {
        $chatService = $this->createStub(ArticleChatServiceInterface::class);
        $chatService->method('getHistory')->willReturn(new MessageBag());

        $messageStore = $this->createStub(ConversationMessageStoreInterface::class);

        $controller = $this->controller($chatService, $messageStore);
        $response = $controller->history('new-conv');

        /** @var array{messages: list<mixed>} $data */
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([], $data['messages']);
    }

    public function testConversationsEndpointReturnsListFromStore(): void
    {
        $chatService = $this->createStub(ArticleChatServiceInterface::class);
        $conversations = [
            [
                'conversationId' => 'conv-1',
                'lastMessageAt' => 1712764800,
                'preview' => 'What is AI?',
            ],
        ];

        $messageStore = $this->createMock(ConversationMessageStoreInterface::class);
        $messageStore->expects(self::once())->method('listConversations')
            ->willReturn($conversations);

        $controller = $this->controller($chatService, $messageStore);
        $response = $controller->conversations();

        /** @var list<array{conversationId: string, lastMessageAt: int, preview: string}> $data */
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(1, $data);
        self::assertSame('conv-1', $data[0]['conversationId']);
        self::assertSame('What is AI?', $data[0]['preview']);
    }

    public function testAnswersComeAsHtmlWithTheSourcesTheyWereGivenFrom(): void
    {
        $answer = Message::ofAssistant('See **[Article #7]** and [the report](https://example.com/r).');
        $answer->getMetadata()->add(ChatSources::METADATA_KEY, [
            [
                'id' => 9,
                'searchSource' => 'keyword',
            ],
            [
                'id' => 7,
                'searchSource' => 'hybrid',
            ],
            [
                'id' => 404,
                'searchSource' => null,
            ],
        ]);
        $older = Message::ofAssistant('An answer from before sources were kept.');

        $chatService = $this->createStub(ArticleChatServiceInterface::class);
        $chatService->method('getHistory')->willReturn(new MessageBag(Message::ofUser('Chips?'), $answer, Message::ofUser('More?'), $older));

        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findByIds')
            ->with([9, 7, 404])
            ->willReturn([$this->article(7, 'Fab halts', 'A fab stops.'), $this->article(9, 'Prices rise', null)]);

        $response = $this->controller($chatService, $this->createStub(ConversationMessageStoreInterface::class), $articles)->history('conv-9');

        /** @var array{messages: list<array{role: string, content: string, html?: string, citedArticles?: list<array<string, mixed>>}>} $data */
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([
            'role' => 'user',
            'content' => 'Chips?',
        ], $data['messages'][0]);
        self::assertSame([
            'role' => 'assistant',
            'content' => 'See **[Article #7]** and [the report](https://example.com/r).',
            'html' => '<p>See <strong>[Article #7]</strong> and <a rel="noopener noreferrer" target="_blank" href="https://example.com/r">the report</a>.</p>',
            'citedArticles' => [
                [
                    'id' => 9,
                    'title' => 'Prices rise',
                    'summary' => null,
                    'url' => 'https://example.com/9',
                    'searchSource' => 'keyword',
                ],
                [
                    'id' => 7,
                    'title' => 'Fab halts',
                    'summary' => 'A fab stops.',
                    'url' => 'https://example.com/7',
                    'searchSource' => 'hybrid',
                ],
            ],
        ], $data['messages'][1]);
        self::assertSame([], $data['messages'][3]['citedArticles'] ?? null);
        self::assertSame('<p>An answer from before sources were kept.</p>', $data['messages'][3]['html'] ?? null);
    }

    public function testWithoutSourcesNoArticlesAreLoaded(): void
    {
        $chatService = $this->createStub(ArticleChatServiceInterface::class);
        $chatService->method('getHistory')->willReturn(new MessageBag(Message::ofUser('Hi'), Message::ofAssistant('Hello')));

        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::never())->method('findByIds');

        $this->controller($chatService, $this->createStub(ConversationMessageStoreInterface::class), $articles)->history('conv-0');
    }

    public function testMalformedSourcesAreIgnored(): void
    {
        $answer = Message::ofAssistant('Hello');
        $answer->getMetadata()->add(ChatSources::METADATA_KEY, [
            'nope',
            [
                'id' => '3',
            ],
            [
                'id' => 5,
                'searchSource' => 1,
            ],
        ]);
        $chatService = $this->createStub(ArticleChatServiceInterface::class);
        $chatService->method('getHistory')->willReturn(new MessageBag($answer));

        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $articles->expects(self::once())->method('findByIds')->with([5])->willReturn([$this->article(5, 'Five', null)]);

        $response = $this->controller($chatService, $this->createStub(ConversationMessageStoreInterface::class), $articles)->history('conv-5');

        /** @var array{messages: list<array{citedArticles: list<array<string, mixed>>}>} $data */
        $data = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame([[
            'id' => 5,
            'title' => 'Five',
            'summary' => null,
            'url' => 'https://example.com/5',
            'searchSource' => null,
        ]], $data['messages'][0]['citedArticles']);
    }

    private function controller(
        ArticleChatServiceInterface $chatService,
        ConversationMessageStoreInterface $messageStore,
        ?ArticleRepositoryInterface $articles = null,
    ): ChatHistoryController {
        return new ChatHistoryController(
            $chatService,
            $messageStore,
            new ChatMarkdownRenderer(),
            $articles ?? $this->createStub(ArticleRepositoryInterface::class),
        );
    }

    private function article(int $id, string $title, ?string $summary): Article
    {
        $category = new Category('Tech', 'tech', 1, '#3B82F6');
        $source = new Source('Heise', 'https://example.com/heise.xml', $category, new \DateTimeImmutable('2026-12-03 08:00:00'));
        $article = new Article($title, 'https://example.com/' . $id, $source, new \DateTimeImmutable('2026-12-03 08:30:00+00:00'));
        new \ReflectionProperty(Article::class, 'id')->setValue($article, $id);
        $article->setSummary($summary);

        return $article;
    }
}
