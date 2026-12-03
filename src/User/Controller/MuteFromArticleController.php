<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Article\Entity\Article;
use App\Article\Repository\ArticleRepositoryInterface;
use App\Shared\Entity\Category;
use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Mutes the source or the category of an article from the card's overflow menu. htmx gets a toast with an undo
 * button (assets/ts/mute-from-card.ts hides the cards the rule matches); a plain form post goes back to the feed.
 */
final readonly class MuteFromArticleController
{
    public function __construct(
        private ControllerHelper $controller,
        private ArticleRepositoryInterface $articleRepository,
        private MuteRuleRepositoryInterface $muteRuleRepository,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/articles/{id}/mute/{kind}', name: 'app_article_mute', requirements: [
        'kind' => 'source|category',
    ], methods: ['POST'])]
    public function __invoke(Request $request, int $id, string $kind): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $isHtmx = $request->headers->has('HX-Request');
        $token = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('mute_article', $token)) {
            return $this->error($isHtmx, 'Invalid CSRF token.', Response::HTTP_FORBIDDEN);
        }

        $article = $this->articleRepository->findById($id);
        if (! $article instanceof Article) {
            return $this->error($isHtmx, 'Article not found.', Response::HTTP_NOT_FOUND);
        }

        $rule = $this->buildRule($user, $article, $kind);
        if (! $rule instanceof MuteRule) {
            return $this->error($isHtmx, 'This article has no category.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $existing = $this->existingRule($user, $rule);
        $created = ! $existing instanceof MuteRule;
        if ($existing instanceof MuteRule) {
            $rule = $existing;
        } else {
            $this->muteRuleRepository->save($rule, flush: true);
        }

        return $this->answer($isHtmx, $rule, $created);
    }

    private function existingRule(User $user, MuteRule $rule): ?MuteRule
    {
        foreach ($this->muteRuleRepository->findByUser($user) as $existing) {
            if ($existing->target() === $rule->target()) {
                return $existing;
            }
        }

        return null;
    }

    private function answer(bool $isHtmx, MuteRule $rule, bool $created): Response
    {
        $message = $created
            ? \sprintf('Muted %s "%s".', strtolower($rule->kind()->label()), $rule->label())
            : \sprintf('"%s" is already muted.', $rule->label());

        if ($isHtmx) {
            return $this->controller->render('mute_rule/_toast.html.twig', [
                'rule' => $rule,
                'created' => $created,
                'message' => $message,
            ]);
        }

        $this->controller->addFlash($created ? 'success' : 'info', $message);

        return new RedirectResponse($this->urlGenerator->generate('app_dashboard'));
    }

    private function buildRule(User $user, Article $article, string $kind): ?MuteRule
    {
        if ($kind === 'source') {
            return MuteRule::forSource($user, $article->getSource(), $this->clock->now());
        }

        $category = $article->getCategory();

        return $category instanceof Category ? MuteRule::forCategory($user, $category, $this->clock->now()) : null;
    }

    private function error(bool $isHtmx, string $message, int $status): Response
    {
        if ($isHtmx) {
            return new Response($message, $status);
        }

        $this->controller->addFlash('error', $message);

        return new RedirectResponse($this->urlGenerator->generate('app_dashboard'));
    }
}
