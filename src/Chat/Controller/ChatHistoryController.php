<?php

declare(strict_types=1);

namespace App\Chat\Controller;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Chat\Service\ArticleChatServiceInterface;
use App\Chat\Service\ChatMarkdownRendererInterface;
use App\Chat\Store\ConversationMessageStoreInterface;
use App\Chat\ValueObject\ChatSources;
use Symfony\AI\Platform\Message\AssistantMessage;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ChatHistoryController
{
    public function __construct(
        private ArticleChatServiceInterface $chatService,
        private ConversationMessageStoreInterface $messageStore,
        private ChatMarkdownRendererInterface $markdown,
        private ArticleRepositoryInterface $articleRepository,
    ) {
    }

    /**
     * Assistant messages carry their answer as HTML and the articles they were given from (`citedArticles`, the
     * shape of the stream's `done` event); sources whose article is gone are left out.
     */
    #[Route('/chat/history/{conversationId}', name: 'app_chat_history', methods: ['GET'])]
    public function history(string $conversationId): JsonResponse
    {
        $messages = array_values(array_filter(
            $this->chatService->getHistory($conversationId)->getMessages(),
            static fn (object $message): bool => $message instanceof UserMessage || $message instanceof AssistantMessage,
        ));
        $sources = array_map(
            static fn (UserMessage|AssistantMessage $message): array => $message instanceof AssistantMessage
                ? ChatSources::fromMetadata($message->getMetadata()->get(ChatSources::METADATA_KEY))
                : [],
            $messages,
        );
        $articles = $this->articlesById(array_merge([], ...$sources));

        $history = [];
        foreach ($messages as $index => $message) {
            $history[] = $this->entry($message, $sources[$index] ?? [], $articles);
        }

        return new JsonResponse([
            'conversationId' => $conversationId,
            'messages' => $history,
        ]);
    }

    #[Route('/chat/conversations', name: 'app_chat_conversations', methods: ['GET'])]
    public function conversations(): JsonResponse
    {
        return new JsonResponse($this->messageStore->listConversations());
    }

    /**
     * @param list<array{id: int, searchSource: string|null}> $sources
     *
     * @return array<int, Article>
     */
    private function articlesById(array $sources): array
    {
        if ($sources === []) {
            return [];
        }

        $articles = [];
        foreach ($this->articleRepository->findByIds(array_values(array_unique(array_column($sources, 'id')))) as $article) {
            $articles[(int) $article->getId()] = $article;
        }

        return $articles;
    }

    /**
     * @param list<array{id: int, searchSource: string|null}> $sources
     * @param array<int, Article>                                $articles
     *
     * @return array<string, mixed>
     */
    private function entry(UserMessage|AssistantMessage $message, array $sources, array $articles): array
    {
        $content = $message->asText() ?? '';
        if ($message instanceof UserMessage) {
            return [
                'role' => 'user',
                'content' => $content,
            ];
        }

        return [
            'role' => 'assistant',
            'content' => $content,
            'html' => $this->markdown->render($content),
            'citedArticles' => $this->cite($sources, $articles),
        ];
    }

    /**
     * @param list<array{id: int, searchSource: string|null}> $sources
     * @param array<int, Article>                                $articles
     *
     * @return list<array{id: int, title: string, summary: string|null, url: string, searchSource: string|null}>
     */
    private function cite(array $sources, array $articles): array
    {
        $cited = [];
        foreach ($sources as $source) {
            $article = $articles[$source['id']] ?? null;
            if ($article instanceof Article) {
                $cited[] = [
                    'id' => $source['id'],
                    'title' => $article->getTitle(),
                    'summary' => $article->getSummary(),
                    'url' => $article->getUrl(),
                    'searchSource' => $source['searchSource'],
                ];
            }
        }

        return $cited;
    }
}
