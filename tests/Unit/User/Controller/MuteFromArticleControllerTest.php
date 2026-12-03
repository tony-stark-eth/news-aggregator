<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Controller;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\Source\Entity\Source;
use App\User\Controller\MuteFromArticleController;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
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
final class MuteFromArticleControllerTest extends TestCase
{
    private ControllerHelper&Stub $helper;

    private ArticleRepositoryInterface&Stub $articles;

    private MuteRuleRepositoryInterface&MockObject $rules;

    private User $user;

    private Source $source;

    private Category $category;

    /**
     * @var list<array{string, string}>
     */
    private array $flashes = [];

    /**
     * @var list<array{string, array<string, mixed>}>
     */
    private array $renders = [];

    private MuteFromArticleController $controller;

    protected function setUp(): void
    {
        $this->helper = $this->createStub(ControllerHelper::class);
        $this->articles = $this->createStub(ArticleRepositoryInterface::class);
        $this->rules = $this->createMock(MuteRuleRepositoryInterface::class);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route): string => '/' . $route);
        $this->user = new User('mute@example.com', 'x');
        $this->category = new Category('Sport', 'sport', 1, '#000000');
        new \ReflectionProperty(Category::class, 'id')->setValue($this->category, 3);
        $this->source = new Source('Loud Feed', 'https://example.com/loud.xml', $this->category, new \DateTimeImmutable());
        new \ReflectionProperty(Source::class, 'id')->setValue($this->source, 7);
        $this->helper->method('addFlash')->willReturnCallback(function (string $type, mixed $message): void {
            $this->flashes[] = [$type, \is_string($message) ? $message : ''];
        });
        $toast = new Response('toast');
        $this->helper->method('render')->willReturnCallback(function (string $view, array $parameters) use ($toast): Response {
            /** @var array<string, mixed> $parameters */
            $this->renders[] = [$view, $parameters];

            return $toast;
        });

        $this->controller = new MuteFromArticleController(
            $this->helper,
            $this->articles,
            $this->rules,
            $urls,
            new MockClock(new \DateTimeImmutable('2026-12-03 09:00:00')),
        );
    }

    public function testAGuestGoesToTheLogin(): void
    {
        $this->helper->method('getUser')->willReturn(null);
        $this->rules->expects(self::never())->method('save');

        $response = ($this->controller)($this->htmx('token'), 1, 'source');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_login', $response->getTargetUrl());
    }

    public function testHtmxMutesTheSourceAndAnswersWithAToast(): void
    {
        $this->signIn($this->article(withCategory: true));
        $this->rules->method('findByUser')->willReturn([]);
        $this->rules->expects(self::once())->method('save')->with(self::callback(
            fn (MuteRule $rule): bool => $rule->getSource() === $this->source && $rule->getUser() === $this->user
                && $rule->getCreatedAt()->format('H:i') === '09:00',
        ), true);

        $response = ($this->controller)($this->htmx('token'), 5, 'source');

        self::assertSame('toast', $response->getContent());
        self::assertCount(1, $this->renders);
        [$view, $parameters] = $this->renders[0];
        self::assertSame('mute_rule/_toast.html.twig', $view);
        self::assertTrue($parameters['created']);
        self::assertSame('Muted source "Loud Feed".', $parameters['message']);
        self::assertSame([], $this->flashes);
    }

    public function testAFormPostMutesTheCategoryAndGoesBackToTheFeed(): void
    {
        $this->signIn($this->article(withCategory: true));
        $this->rules->method('findByUser')->willReturn([]);
        $this->rules->expects(self::once())->method('save')
            ->with(self::callback(fn (MuteRule $rule): bool => $rule->getCategory() === $this->category), true);

        $response = ($this->controller)(new Request(request: [
            '_token' => 'token',
        ]), 5, 'category');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_dashboard', $response->getTargetUrl());
        self::assertSame([['success', 'Muted category "Sport".']], $this->flashes);
    }

    public function testAnExistingRuleIsKeptAndNamed(): void
    {
        $this->signIn($this->article(withCategory: true));
        $existing = MuteRule::forSource($this->user, $this->source, new \DateTimeImmutable());
        $this->rules->method('findByUser')->willReturn([
            MuteRule::forKeyword($this->user, 'other', new \DateTimeImmutable()),
            $existing,
        ]);
        $this->rules->expects(self::never())->method('save');

        ($this->controller)($this->htmx('token'), 5, 'source');
        ($this->controller)(new Request(request: [
            '_token' => 'token',
        ]), 5, 'source');

        [, $parameters] = $this->renders[0];
        self::assertSame($existing, $parameters['rule']);
        self::assertFalse($parameters['created']);
        self::assertSame('"Loud Feed" is already muted.', $parameters['message']);
        self::assertSame([['info', '"Loud Feed" is already muted.']], $this->flashes);
    }

    public function testAnArticleWithoutCategoryCannotMuteItsCategory(): void
    {
        $this->signIn($this->article(withCategory: false));
        $this->rules->expects(self::never())->method('save');

        $htmx = ($this->controller)($this->htmx('token'), 5, 'category');
        $form = ($this->controller)(new Request(request: [
            '_token' => 'token',
        ]), 5, 'category');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $htmx->getStatusCode());
        self::assertSame('This article has no category.', $htmx->getContent());
        self::assertInstanceOf(RedirectResponse::class, $form);
        self::assertSame([['error', 'This article has no category.']], $this->flashes);
    }

    public function testAnInvalidTokenOrAnUnknownArticleMutesNothing(): void
    {
        $this->signIn($this->article(withCategory: true));
        $this->rules->expects(self::never())->method('save');

        $forged = ($this->controller)($this->htmx('wrong'), 5, 'source');
        $missing = ($this->controller)($this->htmx('token'), 6, 'source');
        $form = ($this->controller)(new Request(request: [
            '_token' => 'wrong',
        ]), 5, 'source');

        self::assertSame(Response::HTTP_FORBIDDEN, $forged->getStatusCode());
        self::assertSame('Invalid CSRF token.', $forged->getContent());
        self::assertSame(Response::HTTP_NOT_FOUND, $missing->getStatusCode());
        self::assertSame('Article not found.', $missing->getContent());
        self::assertInstanceOf(RedirectResponse::class, $form);
        self::assertSame('/app_dashboard', $form->getTargetUrl());
        self::assertSame([['error', 'Invalid CSRF token.']], $this->flashes);
    }

    private function article(bool $withCategory): Article
    {
        $article = new Article('Loud news', 'https://example.com/loud/1', $this->source, new \DateTimeImmutable());
        if ($withCategory) {
            $article->setCategory($this->category);
        }

        return $article;
    }

    private function signIn(Article $article): void
    {
        $this->helper->method('getUser')->willReturn($this->user);
        $this->helper->method('isCsrfTokenValid')->willReturnCallback(
            static fn (string $id, ?string $token): bool => $id === 'mute_article' && $token === 'token',
        );
        $this->articles->method('findById')->willReturnCallback(
            static fn (int $id): ?Article => $id === 5 ? $article : null,
        );
    }

    private function htmx(string $token): Request
    {
        $request = new Request();
        $request->headers->set('HX-Request', 'true');
        $request->headers->set('X-CSRF-Token', $token);

        return $request;
    }
}
