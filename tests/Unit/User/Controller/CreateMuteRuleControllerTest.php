<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Controller;

use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\User\Controller\CreateMuteRuleController;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversNothing]
final class CreateMuteRuleControllerTest extends TestCase
{
    private ControllerHelper&Stub $helper;

    private MuteRuleRepositoryInterface&MockObject $rules;

    private SourceRepositoryInterface&Stub $sources;

    private CategoryRepositoryInterface&Stub $categories;

    private User $user;

    /**
     * @var list<array{string, string}>
     */
    private array $flashes = [];

    private CreateMuteRuleController $controller;

    protected function setUp(): void
    {
        $this->helper = $this->createStub(ControllerHelper::class);
        $this->rules = $this->createMock(MuteRuleRepositoryInterface::class);
        $this->sources = $this->createStub(SourceRepositoryInterface::class);
        $this->categories = $this->createStub(CategoryRepositoryInterface::class);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route): string => '/' . $route);
        $this->user = new User('mute@example.com', 'x');
        $this->helper->method('addFlash')->willReturnCallback(function (string $type, mixed $message): void {
            $this->flashes[] = [$type, \is_string($message) ? $message : ''];
        });

        $this->controller = new CreateMuteRuleController(
            $this->helper,
            $this->rules,
            $this->sources,
            $this->categories,
            $urls,
            new MockClock(new \DateTimeImmutable('2026-12-03 09:00:00')),
        );
    }

    public function testAGuestGoesToTheLogin(): void
    {
        $this->helper->method('getUser')->willReturn(null);
        $this->rules->expects(self::never())->method('save');

        self::assertSame('/app_login', $this->target(($this->controller)(new Request())));
    }

    public function testAnInvalidTokenSavesNothing(): void
    {
        $this->signIn(validToken: false);
        $this->rules->expects(self::never())->method('save');

        $response = ($this->controller)($this->post([
            'kind' => 'keyword',
            'keyword' => 'election',
        ]));

        self::assertSame('/app_mute_rules', $this->target($response));
        self::assertSame([['error', 'Invalid CSRF token.']], $this->flashes);
    }

    public function testAKeywordIsMuted(): void
    {
        $this->signIn();
        $this->rules->method('findByUser')->willReturn([]);
        $this->rules->expects(self::once())->method('save')
            ->with(self::callback(fn (MuteRule $rule): bool => $rule->getKeyword() === 'election' && $rule->getUser() === $this->user
                && $rule->getCreatedAt()->format('Y-m-d H:i:s') === '2026-12-03 09:00:00'), true);

        $response = ($this->controller)($this->post([
            'kind' => 'keyword',
            'keyword' => ' Election ',
        ]));

        self::assertSame('/app_mute_rules', $this->target($response));
        self::assertSame([['success', 'Muted keyword "election".']], $this->flashes);
    }

    public function testABadKeywordIsExplained(): void
    {
        $this->signIn();
        $this->rules->expects(self::never())->method('save');

        ($this->controller)($this->post([
            'kind' => 'keyword',
            'keyword' => 'x',
        ]));

        self::assertSame([['error', 'A keyword needs 2 to 100 characters.']], $this->flashes);
    }

    public function testASourceIsMuted(): void
    {
        $this->signIn();
        $source = new Source('Loud Feed', 'https://example.com/loud.xml', new Category('News', 'news', 1, '#000000'), new \DateTimeImmutable());
        $this->sources->method('findById')->willReturnMap([[4, $source]]);
        $this->rules->method('findByUser')->willReturn([]);
        $this->rules->expects(self::once())->method('save')
            ->with(self::callback(static fn (MuteRule $rule): bool => $rule->getSource() === $source), true);

        ($this->controller)($this->post([
            'kind' => 'source',
            'source' => '4',
        ]));

        self::assertSame([['success', 'Muted source "Loud Feed".']], $this->flashes);
    }

    public function testACategoryIsMuted(): void
    {
        $this->signIn();
        $category = new Category('Sport', 'sport', 1, '#000000');
        $this->categories->method('findById')->willReturnMap([[2, $category]]);
        $this->rules->method('findByUser')->willReturn([]);
        $this->rules->expects(self::once())->method('save')
            ->with(self::callback(static fn (MuteRule $rule): bool => $rule->getCategory() === $category), true);

        ($this->controller)($this->post([
            'kind' => 'category',
            'category' => '2',
        ]));

        self::assertSame([['success', 'Muted category "Sport".']], $this->flashes);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function incompleteForms(): iterable
    {
        yield 'no kind' => [[
            'keyword' => 'election',
        ]];
        yield 'unknown kind' => [[
            'kind' => 'regex',
            'keyword' => 'election',
        ]];
        yield 'unknown source' => [[
            'kind' => 'source',
            'source' => '99',
        ]];
        yield 'unknown category' => [[
            'kind' => 'category',
            'category' => '99',
        ]];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('incompleteForms')]
    public function testAnIncompleteFormSavesNothing(array $fields): void
    {
        $this->signIn();
        $this->rules->expects(self::never())->method('save');

        ($this->controller)($this->post($fields));

        self::assertSame([['error', 'Choose a keyword, a source or a category to mute.']], $this->flashes);
    }

    public function testTheSameTargetIsNotMutedTwice(): void
    {
        $this->signIn();
        $this->rules->method('findByUser')->willReturn([
            MuteRule::forKeyword($this->user, 'sport', new \DateTimeImmutable()),
            MuteRule::forKeyword($this->user, 'election', new \DateTimeImmutable()),
        ]);
        $this->rules->expects(self::never())->method('save');

        ($this->controller)($this->post([
            'kind' => 'keyword',
            'keyword' => 'ELECTION',
        ]));

        self::assertSame([['info', '"election" is already muted.']], $this->flashes);
    }

    private function signIn(bool $validToken = true): void
    {
        $this->helper->method('getUser')->willReturn($this->user);
        $this->helper->method('isCsrfTokenValid')->willReturnCallback(
            static fn (string $id, ?string $token): bool => $validToken && $id === 'create_mute_rule' && $token === 'token',
        );
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(array $fields): Request
    {
        return new Request(request: [
            '_token' => 'token',
        ] + $fields);
    }

    private function target(mixed $response): string
    {
        self::assertInstanceOf(RedirectResponse::class, $response);

        return $response->getTargetUrl();
    }
}
