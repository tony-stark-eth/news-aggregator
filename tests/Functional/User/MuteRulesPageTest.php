<?php

declare(strict_types=1);

namespace App\Tests\Functional\User;

use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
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
        self::assertSelectorNotExists('[data-empty-state]');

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

        self::assertSelectorExists('[data-empty-state]');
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

        $client->loginUser($user);

        return [$client, $user];
    }
}
