<?php

declare(strict_types=1);

namespace App\Tests\Functional\Source;

use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Entity\User;
use App\User\Repository\UserRepository;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[CoversNothing]
final class ImportOpmlControllerTest extends WebTestCase
{
    private const string FEED_URL = 'https://opml-preview.example/feed.xml';

    public function testFormExplainsWhatIsImported(): void
    {
        $client = $this->loggedInClient();

        $client->request('GET', '/sources/import');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-import-rules]', 'Uncategorized');
        self::assertSelectorExists('button[name="mode"][value="preview"]');
        self::assertSelectorExists('button[name="mode"][value="import"]');
    }

    public function testCheckFileShowsThePreviewAndSavesNothing(): void
    {
        $client = $this->loggedInClient();
        $token = $this->csrfToken($client);

        $client->request(
            'POST',
            '/sources/import',
            [
                '_token' => $token,
                'mode' => 'preview',
            ],
            [
                'opml_file' => $this->upload(sprintf(
                    '<?xml version="1.0"?><opml version="2.0"><body><outline text="Preview Folder"><outline type="rss" text="Preview Feed" xmlUrl="%s"/></outline></body></opml>',
                    self::FEED_URL,
                )),
            ],
            [
                'HTTP_HX-Request' => 'true',
            ],
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-import-summary]', '1 new feed');
        self::assertSelectorTextContains('[data-import-feed="new"]', 'Preview Feed');
        self::assertSelectorTextContains('[data-import-preview]', 'New categories: Preview Folder');

        self::assertNotInstanceOf(Source::class, self::getContainer()->get(SourceRepositoryInterface::class)->findByFeedUrl(self::FEED_URL));
    }

    public function testAnErrorReplacesOnlyTheResultArea(): void
    {
        $client = $this->loggedInClient();
        $token = $this->csrfToken($client);

        $client->request(
            'POST',
            '/sources/import',
            [
                '_token' => $token,
                'mode' => 'preview',
            ],
            [
                'opml_file' => $this->upload('this is not xml'),
            ],
            [
                'HTTP_HX-Request' => 'true',
            ],
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-import-error]', 'could not parse XML');
        self::assertSelectorNotExists('#opml-form');
    }

    private function loggedInClient(): KernelBrowser
    {
        $client = self::createClient();

        /** @var UserRepository $repository */
        $repository = self::getContainer()->get(UserRepositoryInterface::class);
        $user = $repository->findFirst();
        if (! $user instanceof User) {
            $user = new User('test@example.com', 'hashed');
        }

        $user->setRoles(['ROLE_ADMIN']);
        $repository->save($user, flush: true);
        $client->loginUser($user);

        return $client;
    }

    private function csrfToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/sources/import');

        return (string) $crawler->filter('#opml-form input[name="_token"]')->attr('value');
    }

    private function upload(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'opml');
        self::assertIsString($path);
        file_put_contents($path, $content);

        return new UploadedFile($path, 'feeds.opml', 'text/xml', null, true);
    }
}
