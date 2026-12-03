<?php

declare(strict_types=1);

namespace App\Tests\Functional\Chat;

use App\Article\Entity\Article;
use App\Chat\Store\ConversationMessageStoreInterface;
use App\Chat\ValueObject\ChatSources;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A conversation opened from History shows its answers as HTML and with their sources (#339): the sources go
 * through the real message store (JSON in `chat_messages`) and come back from the article table.
 */
#[CoversNothing]
final class ChatHistoryTest extends WebTestCase
{
    private const string CONVERSATION = 'functional0chat0history0sources0';

    private KernelBrowser $client;

    private EntityManagerInterface $em;

    private Article $article;

    /**
     * @var list<object>
     */
    private array $entities = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        // A plain DBAL table (migrations/Version20260410220000.php); CI builds the test schema from the mapping.
        $this->em->getConnection()->executeStatement(
            'CREATE TABLE IF NOT EXISTS chat_messages (id BIGSERIAL PRIMARY KEY, conversation_id VARCHAR(64) NOT NULL, messages TEXT NOT NULL, added_at INTEGER NOT NULL)',
        );

        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $users->findFirst();
        if (! $user instanceof User) {
            $user = new User('chat-history@example.com', 'hashed');
        }

        $user->setRoles(['ROLE_ADMIN']);
        $users->save($user, flush: true);
        $this->client->loginUser($user);

        $category = new Category('Chat History', 'chat-history', 96, '#22C55E');
        $source = new Source('Chat History Source', 'https://example.com/chat-history.xml', $category, new \DateTimeImmutable());
        $article = new Article('Fab <halted>', 'https://example.com/chat-history/1', $source, new \DateTimeImmutable());
        $article->setSummary('A fab stops.');
        $this->article = $article;
        $this->entities = [$category, $source, $article];
        foreach ($this->entities as $entity) {
            $this->em->persist($entity);
        }

        $this->em->flush();

        $answer = Message::ofAssistant("Two things:\n\n- **Chips** are short\n- <script>alert(1)</script>");
        $answer->getMetadata()->add(ChatSources::METADATA_KEY, ChatSources::fromArticles([[
            'id' => (int) $article->getId(),
            'searchSource' => 'hybrid',
        ]]));

        $store = $this->store();
        $store->save(new MessageBag(Message::ofUser('What about chips?'), $answer));
    }

    protected function tearDown(): void
    {
        $this->store()->drop();
        $this->em->clear();
        foreach (array_reverse($this->entities) as $entity) {
            $this->em->createQuery('DELETE FROM ' . $entity::class . ' e WHERE e.id = :id')
                ->setParameter('id', $this->em->getClassMetadata($entity::class)->getIdentifierValues($entity)['id'] ?? null)
                ->execute();
        }

        parent::tearDown();
    }

    public function testAnOpenedConversationShowsHtmlAndSources(): void
    {
        $this->client->request('GET', '/chat/history/' . self::CONVERSATION);

        self::assertResponseIsSuccessful();
        /** @var array{conversationId: string, messages: list<array<string, mixed>>} $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(self::CONVERSATION, $data['conversationId']);
        self::assertCount(2, $data['messages']);

        $answer = $data['messages'][1];
        self::assertSame('assistant', $answer['role']);
        self::assertSame(
            "<p>Two things:</p>\n<ul>\n<li><strong>Chips</strong> are short</li>\n<li>\n&lt;script&gt;alert(1)&lt;/script&gt;\n</li>\n</ul>",
            $answer['html'],
        );
        self::assertSame([[
            'id' => (int) $this->article->getId(),
            'title' => 'Fab <halted>',
            'summary' => 'A fab stops.',
            'url' => 'https://example.com/chat-history/1',
            'searchSource' => 'hybrid',
        ]], $answer['citedArticles']);
    }

    public function testThePageLoadsTheChatScriptInsteadOfAnInlineOne(): void
    {
        $crawler = $this->client->request('GET', '/chat');

        self::assertResponseIsSuccessful();
        self::assertSame(0, $crawler->filter('main script')->count());
        self::assertCount(1, $crawler->filter('#chat-submit svg[data-chat-send-icon]'));
    }

    private function store(): ConversationMessageStoreInterface
    {
        $store = self::getContainer()->get(ConversationMessageStoreInterface::class);
        $store->setConversationId(self::CONVERSATION);

        return $store;
    }
}
