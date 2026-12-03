<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\Article\Entity\Article;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversNothing]
final class MuteRulesPageTest extends WebTestCase
{
    public function testAKeywordIsMutedListedAndUnmuted(): void
    {
        [$client, $user] = $this->loggedInClient();
        $rules = self::getContainer()->get(MuteRuleRepositoryInterface::class);
        foreach ($rules->findByUser($user) as $rule) {
            $rules->remove($rule, flush: true);
        }

        $crawler = $client->request('GET', '/mute-rules');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-mute-form="keyword"]');
        self::assertSelectorExists('[data-mute-form="source"] select[name="source"]');
        self::assertSelectorExists('[data-mute-form="category"] select[name="category"]');
        self::assertSelectorExists('[data-empty-state]');
        self::assertSelectorExists('a[aria-current="page"][href="/mute-rules"], a[href="/mute-rules"]');

        $client->submit($crawler->filter('[data-mute-form="keyword"]')->form([
            'keyword' => 'Functional Mute',
        ]));
        self::assertResponseRedirects('/mute-rules');
        $crawler = $client->followRedirect();

        self::assertSelectorTextContains('[data-mute-rules] [data-cell="primary"]', 'functional mute');
        self::assertSelectorTextContains('[data-mute-hidden]', 'Your rules hid nothing in the last 7 days.');
        self::assertSelectorTextNotContains('main', 'Nothing is muted.');

        $id = $crawler->filter('[data-mute-rule]')->attr('data-mute-rule');
        self::assertIsString($id);
        $token = $crawler->filter('[data-mute-rule] button')->attr('hx-headers');
        self::assertIsString($token);
        /** @var array{'X-CSRF-Token': string} $headers */
        $headers = json_decode($token, true, flags: \JSON_THROW_ON_ERROR);
        $client->request('POST', '/mute-rules/' . $id . '/delete', [
            '_token' => $headers['X-CSRF-Token'],
        ]);
        self::assertResponseRedirects('/mute-rules');
        $client->followRedirect();

        self::assertSelectorTextContains('[data-empty-state]', 'Nothing is muted.');
        self::assertSelectorNotExists('[data-mute-hidden]');
    }

    public function testASourceIsMutedFromTheCardAndUnmutedWithUndo(): void
    {
        [$client, $user] = $this->loggedInClient();
        $rules = self::getContainer()->get(MuteRuleRepositoryInterface::class);
        foreach ($rules->findByUser($user) as $rule) {
            $rules->remove($rule, flush: true);
        }

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $category = new Category('Card Mute', 'card-mute', 99, '#22C55E');
        $source = new Source('Card Mute Feed', 'https://example.com/card-mute.xml', $category, new \DateTimeImmutable());
        $article = new Article('Card mute article', 'https://example.com/card-mute/1', $source, new \DateTimeImmutable('+1 hour'));
        $article->setCategory($category);
        $article->setPublishedAt(new \DateTimeImmutable('+1 hour'));
        foreach ([$category, $source, $article] as $entity) {
            $em->persist($entity);
        }
        $em->flush();

        try {
            $crawler = $client->request('GET', '/');
            self::assertResponseIsSuccessful();
            $card = $crawler->filter(\sprintf('[data-article-card][data-article-id="%d"]', (int) $article->getId()));
            self::assertSame('source:' . (int) $source->getId(), $card->attr('data-mute-source'));
            self::assertSame('category:' . (int) $category->getId(), $card->attr('data-mute-category'));
            self::assertSelectorExists('#mute-toast');
            $button = $card->filter('[data-card-menu] [data-mute-action="source"]');
            self::assertStringContainsString('Card Mute Feed', $button->text());

            $client->request('POST', (string) $button->attr('hx-post'), server: [
                'HTTP_HX_REQUEST' => 'true',
                'HTTP_X_CSRF_TOKEN' => $this->token($button->attr('hx-headers')),
            ]);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('[data-mute-toast]', 'Muted source "Card Mute Feed".');
            self::assertSelectorExists(\sprintf('[data-mute-toast][data-mute-target="source:%d"]', (int) $source->getId()));
            self::assertCount(1, $rules->findByUser($user));
            $undo = $client->getCrawler()->filter('[data-mute-undo]');

            $client->request('GET', '/mute-rules');
            $row = \sprintf('[data-mute-hidden-article="%d"]', (int) $article->getId());
            self::assertSelectorTextContains($row . ' [data-cell="primary"]', 'Card mute article');
            self::assertSelectorTextContains($row . ' [data-mute-hidden-by]', 'Card Mute Feed');

            $client->request('POST', (string) $undo->attr('hx-post'), server: [
                'HTTP_HX_REQUEST' => 'true',
                'HTTP_X_CSRF_TOKEN' => $this->token($undo->attr('hx-headers')),
            ]);
            self::assertResponseIsSuccessful();
            self::assertSame([], $rules->findByUser($user));
        } finally {
            $em->clear();
            foreach ([Article::class, Source::class, Category::class] as $class) {
                $em->createQuery('DELETE FROM ' . $class . ' e WHERE e.id = :id')->setParameter('id', match ($class) {
                    Article::class => $article->getId(),
                    Source::class => $source->getId(),
                    default => $category->getId(),
                })->execute();
            }
        }
    }

    private function token(?string $headers): string
    {
        self::assertIsString($headers);
        /** @var array{'X-CSRF-Token': string} $decoded */
        $decoded = json_decode($headers, true, flags: \JSON_THROW_ON_ERROR);

        return $decoded['X-CSRF-Token'];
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
