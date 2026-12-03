<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Controller;

use App\User\Controller\DeleteMuteRuleController;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversNothing]
final class DeleteMuteRuleControllerTest extends TestCase
{
    private ControllerHelper&Stub $helper;

    private MuteRuleRepositoryInterface&MockObject $rules;

    private User $user;

    /**
     * @var list<array{string, string}>
     */
    private array $flashes = [];

    private DeleteMuteRuleController $controller;

    protected function setUp(): void
    {
        $this->helper = $this->createStub(ControllerHelper::class);
        $this->rules = $this->createMock(MuteRuleRepositoryInterface::class);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route): string => '/' . $route);
        $this->user = new User('mute@example.com', 'x');
        $this->helper->method('addFlash')->willReturnCallback(function (string $type, mixed $message): void {
            $this->flashes[] = [$type, \is_string($message) ? $message : ''];
        });

        $this->controller = new DeleteMuteRuleController($this->helper, $this->rules, $urls);
    }

    public function testAGuestGoesToTheLogin(): void
    {
        $this->helper->method('getUser')->willReturn(null);
        $this->rules->expects(self::never())->method('remove');

        $response = ($this->controller)(new Request(), 1);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_login', $response->getTargetUrl());
    }

    public function testHtmxRemovesTheRuleWithTheHeaderToken(): void
    {
        $rule = $this->signInWithRule();
        $this->rules->expects(self::once())->method('remove')->with($rule, true);

        $response = ($this->controller)($this->htmx('token'), 5);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        self::assertSame([], $this->flashes);
    }

    public function testAFormPostRemovesTheRuleAndSaysSo(): void
    {
        $rule = $this->signInWithRule();
        $this->rules->expects(self::once())->method('remove')->with($rule, true);

        $response = ($this->controller)(new Request(request: [
            '_token' => 'token',
        ]), 5);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_mute_rules', $response->getTargetUrl());
        self::assertSame([['success', '"election" is no longer muted.']], $this->flashes);
    }

    public function testAnInvalidTokenRemovesNothing(): void
    {
        $this->signInWithRule();
        $this->rules->expects(self::never())->method('remove');

        $htmx = ($this->controller)($this->htmx('wrong'), 5);
        $form = ($this->controller)(new Request(request: [
            '_token' => 'wrong',
        ]), 5);

        self::assertSame(Response::HTTP_FORBIDDEN, $htmx->getStatusCode());
        self::assertSame('Invalid CSRF token.', $htmx->getContent());
        self::assertInstanceOf(RedirectResponse::class, $form);
        self::assertSame([['error', 'Invalid CSRF token.']], $this->flashes);
    }

    public function testARuleOfAnotherUserIsNotFound(): void
    {
        $this->signInWithRule();
        $this->rules->expects(self::never())->method('remove');

        $htmx = ($this->controller)($this->htmx('token'), 6);
        $form = ($this->controller)(new Request(request: [
            '_token' => 'token',
        ]), 6);

        self::assertSame(Response::HTTP_NOT_FOUND, $htmx->getStatusCode());
        self::assertSame('Mute rule not found.', $htmx->getContent());
        self::assertInstanceOf(RedirectResponse::class, $form);
        self::assertSame('/app_mute_rules', $form->getTargetUrl());
        self::assertSame([['error', 'Mute rule not found.']], $this->flashes);
    }

    private function signInWithRule(): MuteRule
    {
        $rule = MuteRule::forKeyword($this->user, 'election', new \DateTimeImmutable());
        $this->helper->method('getUser')->willReturn($this->user);
        $this->helper->method('isCsrfTokenValid')->willReturnCallback(
            static fn (string $id, ?string $token): bool => $id === 'delete_mute_rule' && $token === 'token',
        );
        $this->rules->method('findOneByIdAndUser')->willReturnCallback(
            fn (int $id, User $user): ?MuteRule => $id === 5 && $user === $this->user ? $rule : null,
        );

        return $rule;
    }

    private function htmx(string $token): Request
    {
        $request = new Request();
        $request->headers->set('HX-Request', 'true');
        $request->headers->set('X-CSRF-Token', $token);

        return $request;
    }
}
