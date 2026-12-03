<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\User\Entity\MuteRule;
use App\User\Entity\User;
use App\User\Repository\MuteRuleRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Deletes one of the user's mute rules; htmx gets an empty 200 (the row is swapped out), a form post a redirect.
 */
final readonly class DeleteMuteRuleController
{
    public function __construct(
        private ControllerHelper $controller,
        private MuteRuleRepositoryInterface $muteRuleRepository,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('/mute-rules/{id}/delete', name: 'app_mute_rules_delete', requirements: [
        'id' => '\d+',
    ], methods: ['POST'])]
    public function __invoke(Request $request, int $id): Response
    {
        $user = $this->controller->getUser();
        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_login'));
        }

        $isHtmx = $request->headers->has('HX-Request');
        $token = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
        if (! $this->controller->isCsrfTokenValid('delete_mute_rule', $token)) {
            return $this->fail($isHtmx, 'Invalid CSRF token.', Response::HTTP_FORBIDDEN);
        }

        $rule = $this->muteRuleRepository->findOneByIdAndUser($id, $user);
        if (! $rule instanceof MuteRule) {
            return $this->fail($isHtmx, 'Mute rule not found.', Response::HTTP_NOT_FOUND);
        }

        $this->muteRuleRepository->remove($rule, flush: true);

        if ($isHtmx) {
            return new Response('');
        }

        $this->controller->addFlash('success', \sprintf('"%s" is no longer muted.', $rule->label()));

        return new RedirectResponse($this->urlGenerator->generate('app_mute_rules'));
    }

    private function fail(bool $isHtmx, string $message, int $status): Response
    {
        if ($isHtmx) {
            return new Response($message, $status);
        }

        $this->controller->addFlash('error', $message);

        return new RedirectResponse($this->urlGenerator->generate('app_mute_rules'));
    }
}
